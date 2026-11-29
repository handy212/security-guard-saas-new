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

    public string $routeId = '';

    public string $guardId = '';

    public string $readerId = '';

    public function mount(): void
    {
        $this->authorizeReport();
        $this->from = today()->subDays(6)->toDateString();
        $this->to = today()->toDateString();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to', 'siteId', 'routeId', 'guardId', 'readerId'], true)) {
            $this->resetPage();
        }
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
        $this->sessionId = PatrolSession::forTenant(TenantContext::id())->findOrFail($sessionId)->id;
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

    public function render()
    {
        $this->authorizeReport();
        $tenantId = TenantContext::id();
        $sessions = PatrolSession::forTenant($tenantId)
            ->when($this->siteId !== '', fn (Builder $query) => $query->whereHas('route', fn (Builder $route) => $route->where('site_id', $this->siteId)))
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
            ? PatrolSession::forTenant($tenantId)->with(['route.site', 'route.checkpoints', 'assignedGuard'])->findOrFail($this->sessionId)
            : null;

        $rows = null;
        $days = collect();
        $visited = collect();

        if ($session) {
            $visited = $session->scans()->where('tenant_id', $tenantId)->where('status', 'valid')
                ->pluck('patrol_checkpoint_id')->unique();
            $rows = $this->readingRows($readings->where('checkpoint_scans.patrol_session_id', $session->id));
        } elseif (in_array($this->report, ['history', 'charts'], true)) {
            $readings->whereIn('checkpoint_scans.patrol_session_id', (clone $sessions)->select('patrol_sessions.id'));
            $this->filterDates($readings, 'checkpoint_scans.scanned_at');
            if ($this->report === 'charts') {
                $days = $readings->selectRaw('DATE(checkpoint_scans.scanned_at) AS day, COUNT(*) AS total')
                    ->groupByRaw('DATE(checkpoint_scans.scanned_at)')->orderByDesc('day')->limit(31)->get();
            } else {
                $rows = $this->readingRows($readings);
            }
        } else {
            $this->filterDates($sessions, 'started_at');
            if ($this->readerId !== '') {
                $sessions->whereExists(function ($query) {
                    $query->selectRaw('1')->from('jwm_device_assignments as assignment')
                        ->whereColumn('assignment.tenant_id', 'patrol_sessions.tenant_id')
                        ->whereColumn('assignment.guard_id', 'patrol_sessions.guard_id')
                        ->whereColumn('assignment.starts_at', '<=', 'patrol_sessions.started_at')
                        ->whereColumn('assignment.ends_at', '>', 'patrol_sessions.started_at')
                        ->where('assignment.jwm_device_id', $this->readerId);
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

            $rows = $sessions->with(['route' => fn ($query) => $query->with('site')->withCount('checkpoints'), 'assignedGuard'])
                ->withCount(['scans', 'scans as visited_count' => fn (Builder $query) => $query
                    ->where('status', 'valid')->select(DB::raw('COUNT(DISTINCT patrol_checkpoint_id)'))])
                ->latest('started_at')->latest('id')->simplePaginate(25);
        }

        return view('livewire.reports.patrol-reports', [
            'rows' => $rows,
            'session' => $session,
            'days' => $days,
            'visited' => $visited,
            'sites' => Site::forTenant($tenantId)->orderBy('name')->get(['id', 'name']),
            'routes' => PatrolRoute::forTenant($tenantId)->orderBy('name')->get(['id', 'name']),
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
