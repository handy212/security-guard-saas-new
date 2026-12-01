<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

class TourPlan extends Model
{
    use BelongsToTenant, HasFactory;

    public const WEEKDAYS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
        5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
    ];

    /**
     * @param  Collection<int, Guard>  $guards
     * @return list<array{time: string, days: array<int, string>, guard: string}>
     */
    public function scheduleRows(Collection $guards): array
    {
        return array_map(function (array $schedule) use ($guards): array {
            $days = [];
            foreach (self::WEEKDAYS as $day => $name) {
                $days[$day] = match (true) {
                    in_array($day, $this->week_rest) => 'Rest day',
                    in_array($day, $schedule['days']) => 'Scheduled',
                    default => 'Unscheduled',
                };
            }

            $begin = $schedule['begin_time'].($schedule['begin_next_day'] ? ' (+1 day)' : '');
            $end = $schedule['end_time'].($schedule['end_next_day'] ? ' (+1 day)' : '');

            return [
                'time' => $begin.' – '.$end,
                'days' => $days,
                'guard' => $guards->get($schedule['guard_id'] ?? 0)?->full_name ?? 'Unassigned',
            ];
        }, $this->schedules);
    }

    protected $fillable = [
        'tenant_id', 'site_id', 'name', 'begin_on', 'end_on', 'schedules', 'week_rest', 'special_rest',
    ];

    protected function casts(): array
    {
        return [
            'begin_on' => 'date',
            'end_on' => 'date',
            'schedules' => 'array',
            'week_rest' => 'array',
            'special_rest' => 'array',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function checkpoints(): BelongsToMany
    {
        return $this->belongsToMany(PatrolCheckpoint::class);
    }
}
