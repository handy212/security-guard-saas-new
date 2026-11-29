<div>
    <x-page-shell compact title="Patrol reports" :breadcrumbs="[['label' => 'Reports', 'href' => route('reports.hub')], ['label' => 'Patrols']]">
        <x-slot:actions>
            @if ($session)
                <x-button size="sm" variant="secondary" wire:click="closeSession">Back to report</x-button>
            @elseif (auth()->user()->can('patrols.manage'))
                <x-button size="sm" variant="secondary" :href="route('patrols.index')">Patrol Board</x-button>
            @endif
        </x-slot:actions>

        @if (! $session)
            <nav aria-label="Patrol report views" class="flex flex-wrap gap-2">
                @foreach (['summary' => 'Patrol report', 'history' => 'Reading history', 'charts' => 'Statistics', 'omissions' => 'Omissions'] as $key => $label)
                    <x-button size="sm" type="button" :variant="$report === $key ? 'primary' : 'secondary'"
                        wire:click="showReport('{{ $key }}')" :aria-current="$report === $key ? 'page' : null">{{ $label }}</x-button>
                @endforeach
            </nav>

            <div class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <x-input type="date" wire:model.live="from" label="From" />
                <x-input type="date" wire:model.live="to" label="To" />
                <x-select wire:model.live="siteId" label="Site">
                    <option value="">All sites</option>
                    @foreach ($sites as $site) <option value="{{ $site->id }}">{{ $site->name }}</option> @endforeach
                </x-select>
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
        @endif

        @if ($session)
            <x-section-card :title="$session->route?->name ?? 'Patrol detail'" :description="$session->assignedGuard?->full_name" compact>
                <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($session->route?->checkpoints?->sortBy('sequence') ?? [] as $checkpoint)
                        <li class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                            {{ $checkpoint->name }}
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $visited->contains($checkpoint->id) ? 'Visited' : 'No valid scan' }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-section-card>
        @endif

        @if ($report === 'charts' && ! $session)
            <x-section-card title="Readings by day" compact>
                <div class="max-w-3xl space-y-2">
                    @forelse ($days as $day)
                        <div class="grid grid-cols-[7rem_1fr_3rem] items-center gap-3 text-sm">
                            <span>{{ $day->day }}</span>
                            <progress class="w-full accent-red-700" value="{{ $day->total }}" max="{{ $days->max('total') }}" aria-label="{{ $day->day }}"></progress>
                            <span class="text-right tabular-nums">{{ $day->total }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-zinc-500">No readings match these filters.</p>
                    @endforelse
                </div>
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
            <x-section-card :title="$report === 'omissions' ? 'Missed checkpoints' : 'Patrol sessions'" compact flush>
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
                                    <div class="text-xs text-zinc-500">{{ $patrol->route?->site?->name }}</div>
                                </x-table.td>
                                <x-table.td>{{ $patrol->assignedGuard?->full_name ?? '—' }}</x-table.td>
                                <x-table.td class="whitespace-nowrap">{{ $patrol->started_at?->format('M j, Y H:i:s T') }}</x-table.td>
                                <x-table.td><x-badge :status="$patrol->status" /></x-table.td>
                                <x-table.td class="tabular-nums">
                                    {{ $report === 'omissions' ? max(0, ($patrol->route?->checkpoints_count ?? 0) - $patrol->visited_count) : $patrol->visited_count.' / '.($patrol->route?->checkpoints_count ?? 0) }}
                                </x-table.td>
                                <x-table.td class="tabular-nums">{{ $patrol->scans_count }}</x-table.td>
                            </tr>
                        @empty
                            <x-table.empty colspan="6">No patrol sessions match these filters.</x-table.empty>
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
