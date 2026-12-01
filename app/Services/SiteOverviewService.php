<?php

namespace App\Services;

use App\Enums\ShiftAssignmentStatus;
use App\Models\AttendanceLog;
use App\Models\Incident;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolSession;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Site;
use App\Models\TaskSubmission;
use Illuminate\Support\Collection;

class SiteOverviewService
{
    /**
     * @return array{
     *     guards_assigned: int,
     *     tours_completed: int,
     *     incident_reports: int,
     *     tasks_completed: int,
     *     hours_worked: float,
     *     posts: int,
     *     patrol_routes: int,
     * }
     */
    public function stats(Site $site, int $tenantId): array
    {
        $since = now()->subDays(7);

        $guardsAssigned = ShiftAssignment::query()
            ->where('tenant_id', $tenantId)
            ->where('status', '!=', ShiftAssignmentStatus::CANCELLED->value)
            ->whereHas('shift', fn ($q) => $q
                ->where('site_id', $site->id)
                ->where('ends_at', '>=', now()))
            ->distinct()
            ->count('guard_id');

        $toursCompleted = PatrolSession::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->where('completed_at', '>=', $since)
            ->whereHas('route', fn ($q) => $q->where('site_id', $site->id))
            ->count();

        $incidentReports = Incident::query()
            ->where('tenant_id', $tenantId)
            ->where('site_id', $site->id)
            ->where('created_at', '>=', $since)
            ->count();

        $tasksCompleted = TaskSubmission::query()
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $since)
            ->whereHas('scan.session.route', fn ($q) => $q->where('site_id', $site->id))
            ->count();

        $minutesWorked = (int) AttendanceLog::query()
            ->where('tenant_id', $tenantId)
            ->where('site_id', $site->id)
            ->where('clock_in_at', '>=', $since)
            ->sum('worked_minutes');

        return [
            'guards_assigned' => $guardsAssigned,
            'tours_completed' => $toursCompleted,
            'incident_reports' => $incidentReports,
            'tasks_completed' => $tasksCompleted,
            'hours_worked' => round($minutesWorked / 60, 1),
            'posts' => $site->posts()->count(),
            'patrol_routes' => $site->patrolRoutes()->count(),
        ];
    }

    /**
     * @return list<array{lat: float, lng: float, label: string, meta: string, icon: string}>
     */
    public function mapMarkers(Site $site): array
    {
        if ($site->latitude === null || $site->longitude === null) {
            return [];
        }

        return [[
            'lat' => (float) $site->latitude,
            'lng' => (float) $site->longitude,
            'label' => $site->name,
            'meta' => $site->address ?: 'Site location',
            'icon' => 'property',
        ]];
    }

    /**
     * @param  iterable<PatrolCheckpoint>  $checkpoints
     * @return list<array{lat: float, lng: float, label: string, meta: string, icon: string, sequence: int}>
     */
    public function checkpointMarkers(iterable $checkpoints): array
    {
        $markers = [];
        foreach ($checkpoints as $checkpoint) {
            if ($checkpoint->latitude === null || $checkpoint->longitude === null) {
                continue;
            }

            $markers[] = [
                'lat' => (float) $checkpoint->latitude,
                'lng' => (float) $checkpoint->longitude,
                'label' => $checkpoint->name,
                'meta' => 'Checkpoint '.$checkpoint->sequence.' · '.$checkpoint->route->name,
                'icon' => 'checkpoint',
                'sequence' => (int) $checkpoint->sequence,
            ];
        }

        return $markers;
    }

    /**
     * @return array{lat: float, lng: float, zoom: int}
     */
    public function mapCenter(Site $site): array
    {
        if ($site->latitude !== null && $site->longitude !== null) {
            return [
                'lat' => (float) $site->latitude,
                'lng' => (float) $site->longitude,
                'zoom' => 15,
            ];
        }

        return ['lat' => 5.6037, 'lng' => -0.1870, 'zoom' => 11];
    }

    /**
     * @return Collection<int, Shift>
     */
    public function upcomingShifts(Site $site, int $tenantId, int $limit = 10)
    {
        return Shift::query()
            ->with(['assignments.assignedGuard', 'sitePost'])
            ->where('tenant_id', $tenantId)
            ->where('site_id', $site->id)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit($limit)
            ->get();
    }
}
