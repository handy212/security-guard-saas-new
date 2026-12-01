<div>
    <x-page-shell compact title="Patrol reports" :embedded="$siteScopeId !== null" :show-header="$siteScopeId === null" :breadcrumbs="[['label' => 'Reports', 'href' => route('reports.hub')], ['label' => 'Patrols']]">
        <x-slot:actions>
            @if ($session)
                <x-button size="sm" variant="secondary" wire:click="closeSession">Back to report</x-button>
            @elseif ($siteScopeId === null && auth()->user()->can('patrols.manage'))
                <x-button size="sm" variant="secondary" :href="route('patrols.index')">Patrol Board</x-button>
            @endif
        </x-slot:actions>

        @if ($session && $siteScopeId !== null)
            <x-button size="sm" variant="secondary" wire:click="closeSession">Back to report</x-button>
        @endif

        @if (! $session)
            <nav aria-label="Patrol report views" class="flex flex-wrap gap-2">
                @foreach (['summary' => 'Patrol report', 'history' => 'Reading history', 'charts' => 'Statistics', 'omissions' => 'Omissions'] as $key => $label)
                    <x-button size="sm" type="button" :variant="$report === $key ? 'primary' : 'secondary'"
                        wire:click="showReport('{{ $key }}')" :aria-current="$report === $key ? 'page' : null">{{ $label }}</x-button>
                @endforeach
            </nav>

            <x-section-card title="Filters" compact>
                <x-slot:actions>
                    <x-button size="sm" variant="secondary" wire:click="resetFilters">Reset</x-button>
                </x-slot:actions>
                @if ($siteScopeId !== null)
                    <div class="mb-3 flex flex-wrap gap-2" role="group" aria-label="Date ranges">
                        <x-button size="sm" variant="secondary" wire:click="setDateRange(1)">Today</x-button>
                        <x-button size="sm" variant="secondary" wire:click="setDateRange(7)">Last 7 days</x-button>
                        <x-button size="sm" variant="secondary" wire:click="setDateRange(30)">Last 30 days</x-button>
                    </div>
                @endif
                <div @class([
                    'grid items-end gap-3 sm:grid-cols-2',
                    'lg:grid-cols-3' => $siteScopeId === null,
                    'xl:grid-cols-5' => $siteScopeId !== null,
                ])>
                    <x-input type="date" wire:model.live="from" label="From" />
                    <x-input type="date" wire:model.live="to" label="To" />
                    @if ($siteScopeId === null)
                        <x-select wire:model.live="siteId" label="Site">
                            <option value="">All sites</option>
                            @foreach ($sites as $site) <option value="{{ $site->id }}">{{ $site->name }}</option> @endforeach
                        </x-select>
                    @endif
                    <x-select wire:model.live="routeId" label="Route">
                        <option value="">All routes</option>
                        @foreach ($routes as $route) <option value="{{ $route->id }}">{{ $route->name }}</option> @endforeach
                    </x-select>
                    <x-select wire:model.live="guardId" label="Guard">
                        <option value="">All guards</option>
                        @foreach ($guards as $guard) <option value="{{ $guard->id }}">{{ $guard->full_name }}</option> @endforeach
                    </x-select>
                    <x-select wire:model.live="readerId" label="Reader">
                        <option value="">All readers</option>
                        @foreach ($readers as $reader) <option value="{{ $reader->id }}">{{ $reader->name }}</option> @endforeach
                    </x-select>
                </div>
            </x-section-card>
        @endif

        @if ($session)
            <x-section-card :title="$session->route?->name ?? 'Patrol detail'" :description="$session->assignedGuard?->full_name" compact>
                <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($session->route?->checkpoints?->sortBy('sequence') ?? [] as $checkpoint)
                        <li class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                            {{ $checkpoint->name }}
                            <span @class([
                                'text-xs font-medium',
                                'text-emerald-700 dark:text-emerald-400' => $visited->contains($checkpoint->id),
                                'text-amber-800 dark:text-amber-300' => !$visited->contains($checkpoint->id),
                            ])>{{ $visited->contains($checkpoint->id) ? 'Visited' : 'No valid scan' }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-section-card>
        @endif

        @if ($sessionTotals)
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Patrol totals">
                <x-stat-card compact label="Patrols started" :value="$sessionTotals->total" icon="patrols" />
                <x-stat-card compact label="Completed" :value="$sessionTotals->completed" icon="check" />
                <x-stat-card compact label="In progress" :value="$sessionTotals->in_progress" icon="shifts" />
                <x-stat-card compact label="Missed patrols" :value="$sessionTotals->missed" icon="incidents" />
            </div>
        @endif

        @if ($report === 'charts' && ! $session)
            @if ($days->isNotEmpty())
                @php
                    $totalReadings = $days->sum('total');
                    $validReadings = $days->sum('valid');
                    $peakReadings = $days->max('total');
                @endphp
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-stat-card compact label="Total readings" :value="$totalReadings" icon="patrols" />
                    <x-stat-card compact label="Valid readings" :value="$validReadings" icon="check" />
                    <x-stat-card compact label="Other readings" :value="$totalReadings - $validReadings" icon="incidents" />
                </div>
            @endif
            <x-section-card title="Readings by day" description="Up to 31 days with readings in the selected period" compact>
                <ul class="space-y-3">
                    @forelse ($days as $day)
                        <li class="grid gap-1 text-sm sm:grid-cols-3 sm:items-center sm:gap-3">
                            <time datetime="{{ $day->day }}">{{ $day->day }}</time>
                            <progress class="w-full accent-blue-700 dark:accent-blue-400" value="{{ $day->total }}" max="{{ $peakReadings }}" aria-label="{{ $day->total }} readings on {{ $day->day }}"></progress>
                            <span class="tabular-nums">{{ $day->total }} total · {{ $day->valid }} valid</span>
                        </li>
                    @empty
                        <li class="text-sm text-zinc-500 dark:text-zinc-400">No readings match these filters.</li>
                    @endforelse
                </ul>
            </x-section-card>
        @elseif ($session || $report === 'history')
            <x-section-card title="Checkpoint readings" compact flush>
                <x-data-table>
                    <x-table.head><tr>
                        <x-table.th>Scan time</x-table.th>
                        <x-table.th>Checkpoint</x-table.th>
                        <x-table.th>Guard</x-table.th>
                        <x-table.th>Patrol</x-table.th>
                        <x-table.th>Reader</x-table.th>
                        <x-table.th>Status</x-table.th>
                    </tr></x-table.head>
                    <tbody>
                        @forelse ($rows as $scan)
                            <tr wire:key="report-scan-{{ $scan->id }}">
                                <x-table.td class="whitespace-nowrap tabular-nums">{{ $scan->scanned_at?->format('M j, Y H:i:s T') }}</x-table.td>
                                <x-table.td>{{ $scan->checkpoint?->name ?? '—' }}</x-table.td>
                                <x-table.td>{{ $scan->assignedGuard?->full_name ?? '—' }}</x-table.td>
                                <x-table.td>
                                    @if ($scan->session)
                                        <button type="button" class="page-link" wire:click="openSession({{ $scan->patrol_session_id }})">{{ $scan->session->route?->name ?? 'View patrol' }}</button>
                                    @endif
                                </x-table.td>
                                <x-table.td muted>{{ $scan->reader_number ?? '—' }}</x-table.td>
                                <x-table.td><x-badge :status="$scan->status" /></x-table.td>
                            </tr>
                        @empty
                            <x-table.empty colspan="6">No checkpoint readings found.</x-table.empty>
                        @endforelse
                    </tbody>
                </x-data-table>
            </x-section-card>
        @else
            <x-section-card :title="$report === 'omissions' ? 'Missed checkpoints' : 'Patrol sessions'"
                :description="$report === 'omissions' ? 'Patrols that ended without a valid scan at every checkpoint' : null" compact flush>
                <x-data-table>
                    <x-table.head><tr>
                        <x-table.th>Patrol</x-table.th>
                        <x-table.th>Guard</x-table.th>
                        <x-table.th>Started</x-table.th>
                        <x-table.th>Status</x-table.th>
                        <x-table.th>{{ $report === 'omissions' ? 'Missed' : 'Visited' }}</x-table.th>
                        <x-table.th>Scans</x-table.th>
                    </tr></x-table.head>
                    <tbody>
                        @forelse ($rows as $patrol)
                            <tr wire:key="report-session-{{ $patrol->id }}">
                                <x-table.td>
                                    <button type="button" class="page-link" wire:click="openSession({{ $patrol->id }})">{{ $patrol->route?->name ?? 'View patrol' }}</button>
                                    @if ($siteScopeId === null)
                                        <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $patrol->route?->site?->name }}</div>
                                    @endif
                                </x-table.td>
                                <x-table.td>{{ $patrol->assignedGuard?->full_name ?? '—' }}</x-table.td>
                                <x-table.td class="whitespace-nowrap">{{ $patrol->started_at?->format('M j, Y H:i:s T') }}</x-table.td>
                                <x-table.td><x-badge :status="$patrol->status" /></x-table.td>
                                <x-table.td class="tabular-nums">
                                    @php($expected = $patrol->route?->checkpoints_count ?? 0)
                                    @if ($report === 'omissions')
                                        <span class="font-semibold text-amber-800 dark:text-amber-300">{{ max(0, $expected - $patrol->visited_count) }} missed</span>
                                    @else
                                        <span class="font-medium whitespace-nowrap">{{ $patrol->visited_count }} of {{ $expected }}</span>
                                        @if ($expected > 0 && $siteScopeId !== null)
                                            <progress class="block w-full accent-blue-700 dark:accent-blue-400" value="{{ $patrol->visited_count }}" max="{{ $expected }}"
                                                aria-label="{{ $patrol->visited_count }} of {{ $expected }} checkpoints visited"></progress>
                                        @endif
                                    @endif
                                </x-table.td>
                                <x-table.td class="tabular-nums">{{ $patrol->scans_count }}</x-table.td>
                            </tr>
                        @empty
                            <x-table.empty colspan="6">{{ $report === 'omissions' ? 'No missed checkpoints match these filters.' : 'No patrol sessions match these filters.' }}</x-table.empty>
                        @endforelse
                    </tbody>
                </x-data-table>
            </x-section-card>
        @endif

        @if ($rows)
            {{ $rows->links() }}
        @endif
    </x-page-shell>
</div>
