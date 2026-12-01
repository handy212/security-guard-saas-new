<?php

namespace App\Http\Controllers;

use App\Models\Guard;
use App\Models\Site;
use App\Models\TourPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TourPlanOutputController extends Controller
{
    public function __invoke(Site $site, int $plan, string $format): View|StreamedResponse
    {
        Gate::authorize('view', $site);

        $tourPlan = TourPlan::forTenant($site->tenant_id)->whereBelongsTo($site)->findOrFail($plan);
        $guards = Guard::forTenant($site->tenant_id)
            ->whereKey(array_filter(array_column($tourPlan->schedules, 'guard_id')))
            ->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $rows = $tourPlan->scheduleRows($guards);
        $checkpoints = $tourPlan->checkpoints()->orderBy('name')->pluck('patrol_checkpoints.name')->all();

        if ($format === 'print') {
            return view('livewire.sites.tour-plan-print', compact('site', 'tourPlan', 'rows', 'checkpoints') + ['days' => TourPlan::WEEKDAYS]);
        }

        return response()->streamDownload(function () use ($site, $tourPlan, $rows, $checkpoints): void {
            $handle = fopen('php://output', 'w');
            $write = function (array $fields) use ($handle): void {
                $safeFields = array_map(
                    fn (string $field): string => preg_match('/^(?:[\t\r\n]|\s*[=+@-])/u', $field) ? "'".$field : $field,
                    $fields,
                );
                fputcsv($handle, $safeFields, escape: '');
            };

            $write(['Site', $site->name]);
            $write(['Plan', $tourPlan->name]);
            $write(['Begin date', $tourPlan->begin_on->toDateString()]);
            $write(['End date', $tourPlan->end_on->toDateString()]);
            $write(['Checkpoints', ...$checkpoints]);
            $write(['Weekly rest days', ...array_map(fn (int $day): string => TourPlan::WEEKDAYS[$day], $tourPlan->week_rest)]);
            $write(['Special rest dates', ...$tourPlan->special_rest]);
            $write([]);
            $write(['Start and end time', ...array_values(TourPlan::WEEKDAYS), 'Guard name']);
            foreach ($rows as $row) {
                $write([$row['time'], ...array_values($row['days']), $row['guard']]);
            }
            fclose($handle);
        }, 'tour-plan-'.$tourPlan->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
