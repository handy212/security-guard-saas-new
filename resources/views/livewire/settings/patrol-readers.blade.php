<div>
    <x-page-shell compact title="Patrol readers" :breadcrumbs="[['label' => 'Settings', 'href' => route('settings.index')], ['label' => 'Patrol readers']]">
        <x-slot:actions>
            <x-button size="sm" wire:click="openForm">Register reader</x-button>
        </x-slot:actions>

        <x-sub-sidebar-layout class="settings-workspace">
            <x-slot:sidebar><x-settings-nav /></x-slot:sidebar>
            <div class="min-w-0 space-y-3">
                <x-flash-status />
                @if ($gatewayToken !== null)
                    <x-section-card title="New gateway token" compact>
                        <p class="mb-2 text-sm">Copy this token into <code>JWM_INGEST_TOKEN</code> on the gateway. It is shown only once.</p>
                        <x-input label="Gateway token" :value="$gatewayToken" readonly autocomplete="off" spellcheck="false" />
                        <p class="mt-2 break-all text-xs text-zinc-500">Ingestion path <code>/api/v1/jwm/devices/{{ $gatewayReaderId }}/events</code></p>
                    </x-section-card>
                @endif

                <x-section-card title="Registered readers" compact flush>
                    <x-data-table>
                        <x-table.head><tr>
                            <x-table.th>Reader</x-table.th>
                            <x-table.th>Status</x-table.th>
                            <x-table.th>Current assignment</x-table.th>
                            <x-table.th>Last accepted upload</x-table.th>
                            <x-table.th align="right">Actions</x-table.th>
                        </tr></x-table.head>
                        <tbody>
                            @forelse ($readers as $reader)
                                @php($current = $assignments->get($reader->id, collect()))
                                <tr wire:key="registered-reader-{{ $reader->id }}">
                                    <x-table.td>
                                        {{ $reader->name }}
                                        <div class="font-mono text-xs text-zinc-500">{{ $reader->reader_number }}</div>
                                    </x-table.td>
                                    <x-table.td>
                                        <x-badge :status="$reader->is_active ? 'active' : 'inactive'" />
                                        <div class="mt-1 text-xs text-zinc-500">{{ $reader->bridge_token_id ? 'Token issued' : 'No token' }}</div>
                                    </x-table.td>
                                    <x-table.td>
                                        @if ($current->count() > 1)
                                            Overlapping assignments
                                        @elseif ($current->isNotEmpty())
                                            {{ $guards->get($current->first()->guard_id)?->full_name ?? 'Unassigned' }}
                                            <div class="text-xs text-zinc-500">Until {{ \Illuminate\Support\Carbon::parse($current->first()->ends_at, 'UTC')->format('M j, H:i T') }}</div>
                                        @else
                                            Unassigned
                                        @endif
                                    </x-table.td>
                                    <x-table.td muted class="whitespace-nowrap">
                                        {{ $reader->last_upload_at ? \Illuminate\Support\Carbon::parse($reader->last_upload_at)->format('M j, Y H:i T') : '—' }}
                                    </x-table.td>
                                    <x-table.td align="right">
                                        <div class="table-inline-actions flex-wrap justify-end">
                                            <button type="button" class="table-action" wire:click="edit({{ $reader->id }})">Rename</button>
                                            @if ($reader->is_active)
                                                <button type="button" class="table-action" wire:click="rotateToken({{ $reader->id }})"
                                                    wire:confirm="Issue a new gateway token? Any previous token for this reader will stop working.">{{ $reader->bridge_token_id ? 'Rotate token' : 'Issue token' }}</button>
                                                <button type="button" class="table-action-danger" wire:click="setActive({{ $reader->id }}, false)"
                                                    wire:confirm="Disable this reader and pause its uploads?">Disable</button>
                                            @else
                                                <button type="button" class="table-action" wire:click="setActive({{ $reader->id }}, true)">Enable</button>
                                            @endif
                                            <button type="button" class="table-action-danger" wire:click="delete({{ $reader->id }})"
                                                wire:confirm="Delete this reader and revoke its gateway token? Existing patrol history will be retained.">Delete</button>
                                        </div>
                                    </x-table.td>
                                </tr>
                            @empty
                                <x-table.empty colspan="5">No readers registered.</x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>
                {{ $readers->links() }}
            </div>
        </x-sub-sidebar-layout>
    </x-page-shell>

    @if ($showForm)
        <x-drawer :title="$editingId ? 'Rename reader' : 'Register reader'">
            <x-drawer-form wire:submit="save" :submit-label="$editingId ? 'Save name' : 'Register reader'" target="save">
                <x-form-section title="Reader details">
                    <x-input wire:model="form.name" label="Reader name" maxlength="255" required />
                    @if (! $editingId)
                        <x-input wire:model="form.reader_number" label="Reader serial" inputmode="numeric" maxlength="100" required />
                    @endif
                </x-form-section>
            </x-drawer-form>
        </x-drawer>
    @endif
</div>
