<?php

namespace App\Livewire\Sites;

use App\Models\Guard;
use App\Models\PatrolCheckpoint;
use App\Models\Site;
use App\Models\TourPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class TourPlans extends Component
{
    #[Locked]
    public Site $site;

    #[Locked]
    public ?int $editingPlanId = null;

    #[Locked]
    public int $step = 0;

    public array $planForm = [];

    public string $specialRestDate = '';

    public array $batchForm = [];

    public function mount(Site $site): void
    {
        $this->authorize('view', $site);
        $this->site = $site;
    }

    public function openPlan(?int $id = null): void
    {
        $this->authorize('update', $this->site);
        $this->closePlan();
        $plan = $id === null ? null : $this->plans()->findOrFail($id);
        $this->editingPlanId = $plan?->id;
        $this->planForm = [
            'name' => $plan?->name ?? '',
            'begin_on' => $plan?->begin_on->toDateString() ?? today()->toDateString(),
            'end_on' => $plan?->end_on->toDateString() ?? today()->addYears(10)->toDateString(),
            'checkpoint_ids' => $plan?->checkpoints()->pluck('patrol_checkpoints.id')->map(fn (int $id): string => (string) $id)->all() ?? [],
            'schedules' => $plan?->schedules ?? [],
            'week_rest' => array_map('strval', $plan?->week_rest ?? []),
            'special_rest' => $plan?->special_rest ?? [],
        ];
        $this->step = 1;
    }

    public function closePlan(): void
    {
        $this->reset('step', 'editingPlanId', 'planForm', 'specialRestDate', 'batchForm');
        $this->resetValidation();
    }

    public function nextStep(): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step >= 1 && $this->step < 4, 422);
        $this->validateStep($this->step);
        $this->cancelBatchSchedule();
        $this->step++;
    }

    public function previousStep(): void
    {
        if ($this->step > 1) {
            $this->cancelBatchSchedule();
            $this->step--;
            $this->resetValidation();
        }
    }

    public function addSchedule(): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step === 3, 422);

        $this->planForm['schedules'][] = [
            'days' => ['1'],
            'guard_id' => '',
            'begin_time' => '08:00',
            'begin_next_day' => false,
            'end_time' => '09:00',
            'end_next_day' => false,
            'patrol_minutes' => 60,
            'rest_minutes' => 0,
        ];
    }

    public function openBatchSchedule(): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step === 3, 422);

        $this->batchForm = [
            'days' => array_map('strval', array_keys(TourPlan::WEEKDAYS)),
            'guard_id' => '',
            'begin_time' => '20:00',
            'end_time' => '04:15',
            'end_next_day' => true,
            'patrol_minutes' => 15,
            'rest_minutes' => 45,
        ];
    }

    public function cancelBatchSchedule(): void
    {
        $this->reset('batchForm');
        $this->resetValidation('batchForm.*');
    }

    public function generateBatchSchedule(): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step === 3, 422);

        $batch = $this->validate([
            'batchForm.days' => 'required|array|max:7',
            'batchForm.days.*' => 'required|integer|between:1,7|distinct',
            'batchForm.guard_id' => ['nullable', 'integer', Rule::exists('guards', 'id')->where('tenant_id', $this->site->tenant_id)],
            'batchForm.begin_time' => 'required|date_format:H:i',
            'batchForm.end_time' => 'required|date_format:H:i',
            'batchForm.end_next_day' => 'required|boolean',
            'batchForm.patrol_minutes' => 'required|integer|min:1|max:2880',
            'batchForm.rest_minutes' => 'required|integer|min:0|max:2880',
        ], attributes: [
            'batchForm.days' => 'patrol days',
            'batchForm.guard_id' => 'guard',
            'batchForm.begin_time' => 'start time',
            'batchForm.end_time' => 'end time',
            'batchForm.patrol_minutes' => 'patrol minutes',
            'batchForm.rest_minutes' => 'rest minutes',
        ])['batchForm'];

        $start = $this->minutes($batch['begin_time'], false);
        $end = $this->minutes($batch['end_time'], $batch['end_next_day']);
        $patrol = (int) $batch['patrol_minutes'];
        $interval = $patrol + (int) $batch['rest_minutes'];

        if ($end - $start < $patrol) {
            throw ValidationException::withMessages(['batchForm.end_time' => 'The time range must fit at least one full patrol. Select next day for overnight schedules.']);
        }

        $count = 1 + intdiv($end - $start - $patrol, $interval);
        if ($count + count($this->planForm['schedules']) > 100) {
            throw ValidationException::withMessages(['batchForm.end_time' => 'A plan can contain up to 100 schedules. Shorten the time range or increase the interval.']);
        }

        for ($index = 0; $index < $count; $index++) {
            $begin = $start + $index * $interval;
            $finish = $begin + $patrol;
            $this->planForm['schedules'][] = array_replace($batch, [
                'begin_time' => sprintf('%02d:%02d', intdiv($begin % 1440, 60), $begin % 60),
                'begin_next_day' => $begin >= 1440,
                'end_time' => sprintf('%02d:%02d', intdiv($finish % 1440, 60), $finish % 60),
                'end_next_day' => $finish >= 1440,
            ]);
        }

        $this->cancelBatchSchedule();
    }

    public function removeSchedule(int $index): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step === 3, 422);
        unset($this->planForm['schedules'][$index]);
        $this->resetValidation();
    }

    public function addSpecialRest(): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step === 4, 422);
        $this->validate(['specialRestDate' => 'required|date_format:Y-m-d|after_or_equal:planForm.begin_on|before_or_equal:planForm.end_on'], attributes: ['specialRestDate' => 'special rest date']);
        $dates = array_unique([...$this->planForm['special_rest'], $this->specialRestDate]);
        sort($dates);
        $this->planForm['special_rest'] = $dates;
        $this->reset('specialRestDate');
    }

    public function removeSpecialRest(int $index): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step === 4, 422);
        unset($this->planForm['special_rest'][$index]);
        $this->planForm['special_rest'] = array_values($this->planForm['special_rest']);
        $this->resetValidation();
    }

    public function savePlan(): void
    {
        $this->authorize('update', $this->site);
        abort_unless($this->step === 4, 422);

        $data = [];
        foreach (range(1, 4) as $step) {
            try {
                $data += $this->validateStep($step);
            } catch (ValidationException $exception) {
                $this->step = $step;

                throw $exception;
            }
        }

        $checkpointIds = $data['checkpoint_ids'];
        unset($data['checkpoint_ids']);
        $data['week_rest'] = array_map('intval', $data['week_rest']);
        $data['schedules'] = array_values($data['schedules']);
        foreach ($data['schedules'] as &$schedule) {
            $schedule['days'] = array_map('strval', $schedule['days']);
            $schedule['guard_id'] = filled($schedule['guard_id'] ?? null) ? (int) $schedule['guard_id'] : null;
        }
        unset($schedule);

        DB::transaction(function () use ($data, $checkpointIds): void {
            $plan = $this->editingPlanId === null
                ? new TourPlan(['tenant_id' => $this->site->tenant_id, 'site_id' => $this->site->id])
                : $this->plans()->lockForUpdate()->findOrFail($this->editingPlanId);

            $plan->fill($data)->save();
            $plan->checkpoints()->sync($checkpointIds);
        });

        $this->closePlan();
        session()->flash('status', 'Tour plan saved.');
    }

    public function deletePlan(int $id): void
    {
        $this->authorize('update', $this->site);
        $this->plans()->findOrFail($id)->delete();
        session()->flash('status', 'Tour plan deleted.');
    }

    private function validateStep(int $step): array
    {
        $rules = match ($step) {
            1 => [
                'planForm.name' => 'required|string|max:50',
                'planForm.begin_on' => 'required|date_format:Y-m-d',
                'planForm.end_on' => 'required|date_format:Y-m-d|after_or_equal:planForm.begin_on',
            ],
            2 => [
                'planForm.checkpoint_ids' => 'present|array',
                'planForm.checkpoint_ids.*' => 'integer|distinct',
            ],
            3 => [
                'planForm.schedules' => 'present|array|max:100',
                'planForm.schedules.*' => 'array:days,guard_id,begin_time,begin_next_day,end_time,end_next_day,patrol_minutes,rest_minutes',
                'planForm.schedules.*.days' => 'required|array|max:7',
                'planForm.schedules.*.days.*' => 'required|integer|between:1,7',
                'planForm.schedules.*.guard_id' => ['nullable', 'integer', Rule::exists('guards', 'id')->where('tenant_id', $this->site->tenant_id)],
                'planForm.schedules.*.begin_time' => 'required|date_format:H:i',
                'planForm.schedules.*.end_time' => 'required|date_format:H:i',
                'planForm.schedules.*.begin_next_day' => 'required|boolean',
                'planForm.schedules.*.end_next_day' => 'required|boolean',
                'planForm.schedules.*.patrol_minutes' => 'required|integer|min:1|max:2880',
                'planForm.schedules.*.rest_minutes' => 'required|integer|min:0|max:2880',
            ],
            4 => [
                'planForm.week_rest' => 'present|array|max:7',
                'planForm.week_rest.*' => 'integer|between:1,7|distinct',
                'planForm.special_rest' => 'present|array',
                'planForm.special_rest.*' => 'date_format:Y-m-d|after_or_equal:planForm.begin_on|before_or_equal:planForm.end_on|distinct',
            ],
        };

        $data = validator(['planForm' => $this->planForm], $rules, attributes: [
            'planForm.name' => 'plan name',
            'planForm.begin_on' => 'begin date',
            'planForm.end_on' => 'end date',
            'planForm.special_rest.*' => 'special rest date',
            'planForm.schedules.*.days' => 'patrol days',
            'planForm.schedules.*.guard_id' => 'guard',
            'planForm.schedules.*.begin_time' => 'begin time',
            'planForm.schedules.*.end_time' => 'end time',
            'planForm.schedules.*.patrol_minutes' => 'patrol minutes',
            'planForm.schedules.*.rest_minutes' => 'rest minutes',
        ])->validate()['planForm'];

        if ($step === 2 && $this->siteCheckpoints()->whereKey($data['checkpoint_ids'])->count() !== count($data['checkpoint_ids'])) {
            throw ValidationException::withMessages(['planForm.checkpoint_ids' => 'Select checkpoints that belong to this site.']);
        }

        foreach ($data['schedules'] ?? [] as $index => $schedule) {
            $begin = $this->minutes($schedule['begin_time'], $schedule['begin_next_day']);
            $end = $this->minutes($schedule['end_time'], $schedule['end_next_day']);

            if ($end <= $begin) {
                throw ValidationException::withMessages(["planForm.schedules.$index.end_time" => 'End time must be after begin time. Select next day for overnight patrols.']);
            }
        }

        return $data;
    }

    private function minutes(string $time, bool $nextDay): int
    {
        [$hours, $minutes] = explode(':', $time);

        return $hours * 60 + $minutes + ($nextDay ? 1440 : 0);
    }

    private function plans(): Builder
    {
        return TourPlan::query()->whereBelongsTo($this->site)->where('tenant_id', $this->site->tenant_id);
    }

    private function siteCheckpoints(): Builder
    {
        return PatrolCheckpoint::query()
            ->where('tenant_id', $this->site->tenant_id)
            ->whereHas('route', fn (Builder $route) => $route->where('site_id', $this->site->id));
    }

    public function render()
    {
        $plans = $this->plans()->withCount('checkpoints')->orderBy('name')->get();
        $assignedGuardIds = $plans->flatMap(fn (TourPlan $plan) => collect($plan->schedules)->pluck('guard_id'))
            ->filter()->unique()->values();
        $guards = Guard::forTenant($this->site->tenant_id)
            ->when($this->step !== 3, fn (Builder $query) => $query->whereKey($assignedGuardIds->all()))
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return view('livewire.sites.tour-plans', [
            'plans' => $plans,
            'checkpoints' => $this->step === 2 ? $this->siteCheckpoints()->orderBy('name')->get(['id', 'name']) : collect(),
            'guards' => $guards,
            'days' => TourPlan::WEEKDAYS,
        ]);
    }
}
