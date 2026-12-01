<?php

namespace App\Livewire\Reports;

use App\Models\CheckpointScan;
use App\Models\Guard;
use App\Models\PatrolRoute;
use App\Models\PatrolSession;
use App\Models\Site;
use App\Services\JwmReaderSetup;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class PatrolReports extends Component
{
    use WithoutUrlPagination;
    use WithPagination;

    #[Locked]
    public string $report = 'summary';

    #[Locked]
    public ?int $sessionId = null;

    public string $from = '';

    public string $to = '';

    public string $siteId = '';

    #[Locked]
    public ?int $siteScopeId = null;

    public string $routeId = '';

    public string $guardId = '';

    public string $readerId = '';

    public function mount(?int $siteScopeId = null): void
    {
        $this->authorizeReport();
        if ($siteScopeId !== null) {
            $site = Site::forTenant(TenantContext::id())->findOrFail($siteScopeId);
            $this->authorize('view', $site);
            $this->siteScopeId = $site->id;
        }

        $this->setDefaultDates();
    }

    private function setDefaultDates(): void
    {
        $this->setDateRange(7);
    }

    public function setDateRange(int $days): void
    {
        $this->authorizeReport();
        abort_unless(in_array($days, [1, 7, 30], true), 422);

        $today = today();
        $this->from = $today->copy()->subDays($days - 1)->toDateString();
        $this->to = $today->toDateString();
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if ($property === 'siteId') {
            $this->reset('routeId');
        }
        if (in_array($property, ['from', 'to', 'siteId', 'routeId', 'guardId', 'readerId'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->authorizeReport();
        $this->reset('siteId', 'routeId', 'guardId', 'readerId');
        $this->setDefaultDates();
    }

    public function showReport(string $report): void
    {
        $this->authorizeReport();
        abort_unless(in_array($report, ['summary', 'history', 'charts', 'omissions'], true), 404);
        $this->report = $report;
        $this->sessionId = null;
        $this->resetPage();
    }

    public function openSession(int $sessionId): void
    {
        $this->authorizeReport();
        $this->sessionId = $this->siteSessions(TenantContext::id())->findOrFail($sessionId)->id;
        $this->resetPage();
    }

    public function closeSession(): void
    {
        $this->sessionId = null;
        $this->resetPage();
    }

    private function authorizeReport(): void
    {
        abort_unless(auth()->user()?->can('reports.approve'), 403);
    }

    private function siteSessions(int $tenantId): Builder
    {
        $siteId = $this->siteScopeId ?? $this->siteId;

        return PatrolSession::forTenant($tenantId)
            ->when($siteId !== '', fn (Builder $query) => $query
                ->whereHas('route', fn (Builder $route) => $route->where('site_id', $siteId)));
    }

    public function render()
    {
        $this->authorizeReport();
        $tenantId = TenantContext::id();
        $siteId = $this->siteScopeId ?? $this->siteId;
        $sessions = $this->siteSessions($tenantId)
            ->when($this->routeId !== '', fn (Builder $query) => $query->where('patrol_route_id', $this->routeId))
            ->when($this->guardId !== '', fn (Builder $query) => $query->where('guard_id', $this->guardId));

        $readings = CheckpointScan::query()->where('checkpoint_scans.tenant_id', $tenantId)
            ->leftJoin('jwm_device_events as event', function ($join) {
                $join->on('event.checkpoint_scan_id', '=', 'checkpoint_scans.id')
                    ->on('event.tenant_id', '=', 'checkpoint_scans.tenant_id');
            })
            ->leftJoin('jwm_devices as reader', function ($join) {
                $join->on('reader.id', '=', 'event.jwm_device_id')->on('reader.tenant_id', '=', 'event.tenant_id');
            })
            ->when($this->readerId !== '', fn (Builder $query) => $query->where('reader.id', $this->readerId));

        $session = $this->sessionId
            ? $this->siteSessions($tenantId)->with(['route.site', 'route.checkpoints', 'assignedGuard'])->findOrFail($this->sessionId)
            : null;

        $rows = null;
        $days = collect();
        $visited = collect();
        $sessionTotals = null;

        if ($session) {
            $visited = $session->scans()->where('tenant_id', $tenantId)->where('status', 'valid')
                ->pluck('patrol_checkpoint_id')->unique();
            $rows = $this->readingRows($readings->where('checkpoint_scans.patrol_session_id', $session->id));
        } elseif (in_array($this->report, ['history', 'charts'], true)) {
            $readings->whereIn('checkpoint_scans.patrol_session_id', (clone $sessions)->select('patrol_sessions.id'));
            $this->filterDates($readings, 'checkpoint_scans.scanned_at');
            if ($this->report === 'charts') {
                $days = $readings->selectRaw(
                    'DATE(checkpoint_scans.scanned_at) AS day, COUNT(DISTINCT checkpoint_scans.id) AS total, COUNT(DISTINCT CASE WHEN checkpoint_scans.status = ? THEN checkpoint_scans.id END) AS valid',
                    ['valid'],
                )->groupByRaw('DATE(checkpoint_scans.scanned_at)')->orderByDesc('day')->limit(31)->get();
            } else {
                $rows = $this->readingRows($readings);
            }
        } else {
            $this->filterDates($sessions, 'started_at');
            if ($this->readerId !== '') {
                $sessions->where(function (Builder $matches) {
                    $matches->whereExists(fn ($query) => $query->selectRaw('1')
                        ->from('jwm_device_events as event')
                        ->join('checkpoint_scans as scan', 'scan.id', '=', 'event.checkpoint_scan_id')
                        ->whereColumn('event.tenant_id', 'patrol_sessions.tenant_id')
                        ->whereColumn('scan.patrol_session_id', 'patrol_sessions.id')
                        ->where('event.jwm_device_id', $this->readerId))
                        ->orWhereExists(fn ($query) => $query->selectRaw('1')->from('jwm_device_assignments as assignment')
                            ->whereColumn('assignment.tenant_id', 'patrol_sessions.tenant_id')
                            ->whereColumn('assignment.guard_id', 'patrol_sessions.guard_id')
                            ->whereColumn('assignment.starts_at', '<=', 'patrol_sessions.started_at')
                            ->whereColumn('assignment.ends_at', '>', 'patrol_sessions.started_at')
                            ->where('assignment.jwm_device_id', $this->readerId))
                        ->orWhereExists(fn ($query) => $query->selectRaw('1')->from('jwm_devices as placed_reader')
                            ->join('patrol_routes as session_route', 'session_route.id', '=', 'patrol_sessions.patrol_route_id')
                            ->leftJoin('jwm_device_placement_history as placement', fn ($join) => $join
                                ->where('placement.id', '=', DB::table('jwm_device_placement_history as history')
                                    ->select('history.id')->whereColumn('history.jwm_device_id', 'placed_reader.id')
                                    ->whereColumn('history.ended_at', '>', 'patrol_sessions.started_at')
                                    ->orderBy('history.ended_at')->orderBy('history.id')->limit(1)))
                            ->whereColumn('placed_reader.tenant_id', 'patrol_sessions.tenant_id')
                            ->where('placed_reader.id', $this->readerId)
                            ->where(fn ($reader) => $reader->whereNull('placed_reader.created_at')
                                ->orWhereColumn('placed_reader.created_at', '<=', 'patrol_sessions.started_at'))
                            ->whereRaw('session_route.site_id = CASE WHEN placement.id IS NULL THEN placed_reader.site_id ELSE placement.site_id END'));
                });
            }
            if ($this->report === 'omissions') {
                $sessions->where(function (Builder $query) {
                    $query->whereIn('status', ['completed', 'missed'])
                        ->orWhere(fn (Builder $active) => $active->where('status', 'in_progress')
                            ->whereHas('shiftAssignment.shift', fn (Builder $shift) => $shift->where('ends_at', '<=', now())));
                })->whereExists(function ($query) {
                    $query->selectRaw('1')->from('patrol_checkpoints as expected')
                        ->whereColumn('expected.patrol_route_id', 'patrol_sessions.patrol_route_id')
                        ->whereColumn('expected.tenant_id', 'patrol_sessions.tenant_id')
                        ->whereNotExists(function ($scan) {
                            $scan->selectRaw('1')->from('checkpoint_scans')
                                ->whereColumn('checkpoint_scans.tenant_id', 'patrol_sessions.tenant_id')
                                ->whereColumn('patrol_session_id', 'patrol_sessions.id')
                                ->whereColumn('patrol_checkpoint_id', 'expected.id')
                                ->where('status', 'valid');
                        });
                });
            }

            if ($this->report === 'summary' && $this->siteScopeId !== null) {
                $sessionTotals = (clone $sessions)->toBase()->selectRaw(
                    'COUNT(*) AS total, COUNT(CASE WHEN status = ? THEN 1 END) AS completed, COUNT(CASE WHEN status = ? THEN 1 END) AS in_progress, COUNT(CASE WHEN status = ? THEN 1 END) AS missed',
                    ['completed', 'in_progress', 'missed'],
                )->first();
            }

            $rows = $sessions->with(['route' => fn ($query) => $query->with('site')->withCount('checkpoints'), 'assignedGuard'])
                ->withCount(['scans', 'scans as visited_count' => fn (Builder $query) => $query
                    ->where('status', 'valid')
                    ->whereExists(fn ($checkpoint) => $checkpoint->selectRaw('1')->from('patrol_checkpoints')
                        ->whereColumn('patrol_checkpoints.id', 'checkpoint_scans.patrol_checkpoint_id')
                        ->whereColumn('patrol_checkpoints.patrol_route_id', 'patrol_sessions.patrol_route_id'))
                    ->select(DB::raw('COUNT(DISTINCT patrol_checkpoint_id)'))])
                ->latest('started_at')->latest('id')->simplePaginate(25);
        }

        return view('livewire.reports.patrol-reports', [
            'rows' => $rows,
            'session' => $session,
            'days' => $days,
            'visited' => $visited,
            'sessionTotals' => $sessionTotals,
            'sites' => $this->siteScopeId === null ? Site::forTenant($tenantId)->orderBy('name')->get(['id', 'name']) : collect(),
            'routes' => PatrolRoute::forTenant($tenantId)->when($siteId !== '', fn (Builder $query) => $query->where('site_id', $siteId))
                ->orderBy('name')->get(['id', 'name']),
            'guards' => Guard::forTenant($tenantId)->orderBy('first_name')->get(),
            'readers' => app(JwmReaderSetup::class)->readers($tenantId),
        ])->layout('layouts.app');
    }

    private function filterDates(Builder $query, string $column): void
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $this->from)) {
            $query->whereDate($column, '>=', $this->from);
        }
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $this->to)) {
            $query->whereDate($column, '<=', $this->to);
        }
    }

    private function readingRows(Builder $readings)
    {
        return $readings->select(['checkpoint_scans.*', 'reader.reader_number'])
            ->with(['checkpoint', 'assignedGuard', 'session.route.site'])
            ->latest('checkpoint_scans.scanned_at')->latest('checkpoint_scans.id')->simplePaginate(25);
    }
}
