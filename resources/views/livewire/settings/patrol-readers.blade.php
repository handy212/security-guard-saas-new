<div>
    <x-page-shell compact title="Patrol readers" :breadcrumbs="[['label' => 'Settings', 'href' => route('settings.index')], ['label' => 'Patrol readers']]">
        <x-slot:actions>
            @can('reports.approve')
                <x-button size="sm" variant="secondary" :href="route('reports.patrols')">Patrol reports</x-button>
            @endcan
            <x-button size="sm" wire:click="openForm">Register reader</x-button>
        </x-slot:actions>

        <x-sub-sidebar-layout class="settings-workspace">
            <x-slot:sidebar><x-settings-nav /></x-slot:sidebar>
            <div class="min-w-0 space-y-3">
                <x-flash-status />
                @if ($gatewayToken !== null)
                    <x-section-card title="New gateway token" compact>
                        <p class="mb-2 text-sm">Copy this token into <code>JWM_INGEST_TOKEN</code> on the gateway. It is shown only once.</p>
                        <div class="flex flex-wrap items-end gap-2" x-data="{ feedback: '' }">
                            <div class="min-w-0 flex-1">
                                <x-input id="reader-gateway-token" label="Gateway token" :value="$gatewayToken" readonly autocomplete="off" spellcheck="false" />
                            </div>
                            <x-button size="sm" variant="secondary"
                                @click="const token = document.getElementById('reader-gateway-token'); try { await navigator.clipboard.writeText(token.value); feedback = 'Token copied.' } catch { token.select(); feedback = 'Token selected. Copy it manually.' }">Copy token</x-button>
                            <span class="sr-only" role="status" x-text="feedback"></span>
                        </div>
                        <p class="mt-2 break-all text-xs text-zinc-500">Ingestion path <code>/api/v1/jwm/devices/{{ $gatewayReaderId }}/events</code></p>
                    </x-section-card>
                @endif

                <x-section-card title="Registered readers" compact flush>
                    <div class="flex flex-wrap items-end gap-3 px-4 py-3">
                        <div class="min-w-0 flex-1">
                            <x-search-input wire:model.live.debounce.300ms="search" placeholder="Search name or serial…" />
                        </div>
                        <x-select wire:model.live="readerStatus" aria-label="Reader status">
                            <option value="">All statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </x-select>
                        @if (filled($search) || filled($readerStatus))
                            <x-button size="sm" variant="secondary" wire:click="clearFilters">Clear filters</x-button>
                        @endif
                    </div>
                    <x-data-table>
                        <x-table.head><tr>
                            <x-table.th>Reader</x-table.th>
                            <x-table.th>Status</x-table.th>
                            <x-table.th responsive="md">Reader access</x-table.th>
                            <x-table.th responsive="lg">Last accepted upload</x-table.th>
                            <x-table.th align="right">Actions</x-table.th>
                        </tr></x-table.head>
                        <tbody>
                            @forelse ($readers as $reader)
                                <tr wire:key="registered-reader-{{ $reader->id }}">
                                    <x-table.td>
                                        <span class="font-medium">{{ $reader->name }}</span>
                                        <div class="font-mono text-xs text-zinc-500">{{ $reader->reader_number }}</div>
                                        <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ $clients->get($reader->client_account_id)?->name ?? 'No client assigned' }}
                                            @if ($site = $assignedSites->get($reader->site_id))
                                                · {{ $site->name }}
                                            @endif
                                        </div>
                                    </x-table.td>
                                    <x-table.td>
                                        <x-badge :status="$reader->is_active ? 'active' : 'inactive'" />
                                        <div class="mt-1 text-xs text-zinc-500">{{ $reader->bridge_token_id ? 'Token issued' : 'No token' }}</div>
                                    </x-table.td>
                                    <x-table.td responsive="md">
                                        @if (! $reader->is_active)
                                            Disabled
                                        @elseif ($assignedSites->has($reader->site_id))
                                            Guards on shift at this site
                                        @else
                                            No site assigned
                                        @endif
                                    </x-table.td>
                                    <x-table.td responsive="lg" muted class="whitespace-nowrap">
                                        {{ $reader->last_upload_at ? \Illuminate\Support\Carbon::parse($reader->last_upload_at)->format('M j, Y H:i T') : 'No uploads yet' }}
                                    </x-table.td>
                                    <x-table.td align="right">
                                        <div class="table-inline-actions flex-wrap justify-end">
                                            <button type="button" class="table-action" wire:click="edit({{ $reader->id }})">Edit</button>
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
                                <x-table.empty colspan="5">{{ filled($search) || filled($readerStatus) ? 'No readers match these filters.' : 'No readers registered.' }}</x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>
                {{ $readers->links() }}
            </div>
        </x-sub-sidebar-layout>
    </x-page-shell>

    @if ($showForm)
        <x-drawer :title="$editingId ? 'Edit reader' : 'Register reader'">
            <x-drawer-form wire:submit="save" :submit-label="$editingId ? 'Save changes' : 'Register reader'" target="save">
                <x-form-section title="Reader details">
                    <x-input wire:model="form.name" label="Device name" placeholder="e.g. Main Gate Reader" maxlength="255" required />
                    @if ($editingId)
                        <x-input wire:model="form.reader_number" label="Reader serial" readonly hint="This serial identifies the device during uploads." />
                    @else
                        <x-input wire:model="form.reader_number" label="Reader serial" inputmode="numeric" maxlength="100"
                            hint="Enter the serial from the device, including any leading zeros." required />
                    @endif
                </x-form-section>
                <x-form-section title="Assignment">
                    <x-select wire:model.live="form.client_account_id" label="Client">
                        <option value="">No client assigned</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}">{{ $client->name }}</option>
                        @endforeach
                    </x-select>
                    <x-select wire:key="reader-site-options-{{ $selectedClientId }}" wire:model="form.site_id" label="Site" hint="Guards on shift at this site can use this reader."
                        :disabled="$selectedClientId === null">
                        <option value="">{{ $selectedClientId === null ? 'Select a client first' : 'No site assigned' }}</option>
                        @foreach ($availableSites as $site)
                            <option value="{{ $site->id }}">{{ $site->name }}</option>
                        @endforeach
                    </x-select>
                </x-form-section>
            </x-drawer-form>
        </x-drawer>
    @endif
</div>
