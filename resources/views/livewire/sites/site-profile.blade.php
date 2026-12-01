<div class="site-profile-page">
    <x-page-shell
        :compact="$activeTab === 'overview'"
        :title="$site->name"
        :description="$site->clientAccount?->name ?? 'Post site'"
    >
        <x-slot:actions>
            <x-button variant="secondary" :href="route('sites.index')">Back to sites</x-button>
            @if ($site->clientAccount)
                <x-button variant="secondary" :href="route('clients.show', $site->clientAccount)">Client profile</x-button>
            @endif
        </x-slot:actions>

        <x-flash-status type="success" />

        <x-profile-meta :items="array_filter([
            ['type' => 'badge', 'value' => $site->status],
            $site->clientAccount ? ['type' => 'text', 'value' => $site->clientAccount->name] : null,
            $site->address ? ['type' => 'text', 'value' => $site->address] : null,
        ])" />

        <x-profile-layout :tabs="$profileTabs" :active="$activeTab">
        @if ($activeTab === 'overview')
            <div class="profile-overview space-y-3">
                <x-section-card title="Last 7 days" compact flush>
                    <div class="overview-stat-grid">
                        <x-stat-card compact label="Guards assigned" :value="$stats['guards_assigned']" icon="guards" hint="Upcoming shifts" />
                        <x-stat-card compact label="Tours completed" :value="$stats['tours_completed']" icon="patrols" />
                        <x-stat-card compact label="Incident reports" :value="$stats['incident_reports']" icon="incidents" tone="warning" />
                        <x-stat-card compact label="Tasks completed" :value="$stats['tasks_completed']" icon="check" />
                        <x-stat-card compact label="Hrs worked" :value="$stats['hours_worked']" icon="schedules" tone="info" />
                        <button type="button" wire:click="setTab('post_orders')" class="min-w-0 text-left">
                            <x-stat-card compact label="Posts" :value="$stats['posts']" icon="sites" class="h-full w-full" />
                        </button>
                    </div>
                </x-section-card>

                <div class="profile-overview-columns">
                    <div class="min-w-0 space-y-3">
                        <x-section-card title="Site location" compact flush wire:key="site-map-{{ $site->id }}">
                            @if (count($mapMarkers) > 0)
                                <div class="p-0">
                                    <x-map
                                        id="site-overview-map-{{ $site->id }}"
                                        height="220px"
                                        :lat="$mapCenter['lat']"
                                        :lng="$mapCenter['lng']"
                                        :zoom="$mapCenter['zoom']"
                                        :markers="$mapMarkers"
                                    />
                                </div>
                                <p class="border-t border-zinc-100 px-4 py-2 text-xs tabular-nums text-zinc-500 dark:border-zinc-800">Geofence radius: {{ $site->geofence_radius_meters ?? 150 }}m</p>
                            @else
                                <div class="p-4">
                                    <x-empty-state compact title="No coordinates set" description="Add latitude and longitude on the Geofence tab.">
                                        <x-slot:actions>
                                            <x-button size="sm" variant="secondary" wire:click="setTab('tours')">Set geofence</x-button>
                                        </x-slot:actions>
                                    </x-empty-state>
                                </div>
                            @endif
                        </x-section-card>

                        <x-section-card title="Upcoming shifts" compact>
                            @if ($upcomingShifts->isEmpty())
                                <p class="text-sm text-zinc-500 dark:text-zinc-400">No upcoming shifts. Schedule shifts from the Schedules module.</p>
                            @else
                                <x-data-table>
                                    <x-table.head>
                                        <tr>
                                            <x-table.th>When</x-table.th>
                                            <x-table.th responsive="md">Post</x-table.th>
                                            <x-table.th responsive="lg">Guards</x-table.th>
                                        </tr>
                                    </x-table.head>
                                    <tbody>
                                        @foreach ($upcomingShifts as $shift)
                                            <tr class="table-row-hover" wire:key="shift-{{ $shift->id }}">
                                                <x-table.td class="font-medium tabular-nums">{{ $shift->starts_at?->format('M j, Y H:i') }}</x-table.td>
                                                <x-table.td responsive="md" muted>{{ $shift->sitePost?->name ?? '—' }}</x-table.td>
                                                <x-table.td responsive="lg" muted>
                                                    {{ $shift->assignments->map(fn ($a) => $a->assignedGuard?->full_name)->filter()->join(', ') ?: '—' }}
                                                </x-table.td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </x-data-table>
                            @endif
                        </x-section-card>
                    </div>

                    <x-section-card title="General information" compact>
                        <dl class="profile-dl">
                            <div class="profile-dl-row">
                                <dt class="profile-dl-label">Site</dt>
                                <dd class="profile-dl-value">{{ $site->name }}</dd>
                            </div>
                            <div class="profile-dl-row">
                                <dt class="profile-dl-label">Client</dt>
                                <dd class="profile-dl-value font-normal">{{ $site->clientAccount?->name ?? '—' }}</dd>
                            </div>
                            <div class="profile-dl-row">
                                <dt class="profile-dl-label">Address</dt>
                                <dd class="profile-dl-value font-normal">{{ $site->address ?: '—' }}</dd>
                            </div>
                            <div class="profile-dl-row">
                                <dt class="profile-dl-label">Posts</dt>
                                <dd class="profile-dl-value tabular-nums font-normal">{{ $stats['posts'] }}</dd>
                            </div>
                            <div class="profile-dl-row">
                                <dt class="profile-dl-label">Patrol routes</dt>
                                <dd class="profile-dl-value tabular-nums font-normal">{{ $stats['patrol_routes'] }}</dd>
                            </div>
                            <div class="profile-dl-row">
                                <dt class="profile-dl-label">Emergency contacts</dt>
                                <dd class="profile-dl-value tabular-nums font-normal">{{ $site->emergencyContacts->count() }}</dd>
                            </div>
                            <div class="profile-dl-row">
                                <dt class="profile-dl-label">Status</dt>
                                <dd class="text-right"><x-badge :status="$site->status" /></dd>
                            </div>
                        </dl>
                        <div class="mt-2 flex flex-wrap gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                            <x-button size="sm" variant="secondary" wire:click="setTab('profile')">Edit profile</x-button>
                            <x-button size="sm" variant="secondary" wire:click="setTab('contacts')">Manage contacts</x-button>
                        </div>
                    </x-section-card>
                </div>
            </div>
        @endif

        @if ($activeTab === 'profile')
            <div class="space-y-4">
                <x-form-card title="Site profile" description="Name, client, address, and guard instructions">
                    <form wire:submit="saveProfile" class="grid gap-3 sm:grid-cols-2">
                        <x-input wire:model.live="profileForm.name" label="Site name" class="sm:col-span-2" />
                        <x-select wire:model.live="profileForm.client_account_id" label="Client" class="sm:col-span-2">
                            @foreach ($clients as $client)
                                <option value="{{ $client->id }}">{{ $client->name }}</option>
                            @endforeach
                        </x-select>
                        <x-select wire:model.live="profileForm.supervisor_user_id" label="Site supervisor" class="sm:col-span-2">
                            <option value="">No supervisor assigned</option>
                            @foreach ($supervisorCandidates as $candidate)
                                <option value="{{ $candidate->id }}">
                                    {{ $candidate->name }}{{ $candidate->phone ? ' · '.$candidate->phone : '' }}
                                </option>
                            @endforeach
                        </x-select>
                        <x-input wire:model.live="profileForm.address" label="Address" class="sm:col-span-2" />
                        <x-select wire:model.live="profileForm.status" label="Status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </x-select>
                        <div class="sm:col-span-2">
                            <label for="site-profileForm-instructions" class="form-label">Site instructions</label>
                            <textarea id="site-profileForm-instructions" wire:model.live="profileForm.instructions" rows="4" class="form-input mt-1"></textarea>
                        </div>
                        <div class="sm:col-span-2">
                            <x-button type="submit">Save profile</x-button>
                        </div>
                    </form>
                </x-form-card>

                <x-form-card title="Patriot site link" description="Use the Patriot client reference to route incoming alarm dispatches to this site. Leave blank to remove the link.">
                    <form wire:submit="savePatriotMapping" class="flex flex-wrap items-end gap-3">
                        <x-input wire:model="patriotClientRef" label="Patriot client reference" />
                        <x-button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="savePatriotMapping">Save Patriot link</x-button>
                    </form>
                </x-form-card>

                <x-form-card title="Site preferences" description="Clock-in, notifications, and patrol defaults">
                    <form wire:submit="saveSettings" class="space-y-4 max-w-lg">
                        <label class="grid gap-1 text-sm font-medium">Coverage risk level
                            <select wire:model="settingsForm.risk_level" class="rounded-lg border border-zinc-300 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                                <option value="standard">Standard</option>
                                <option value="high">High</option>
                                <option value="critical">Critical</option>
                            </select>
                        </label>
                        @error('settingsForm.risk_level') <p class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" wire:model.live="settingsForm.require_geofence_clock_in" class="rounded border-zinc-300">
                            Require geofence for clock-in
                        </label>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" wire:model.live="settingsForm.notify_on_incident" class="rounded border-zinc-300">
                            Notify supervisors on new incidents
                        </label>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" wire:model.live="settingsForm.show_in_client_portal" class="rounded border-zinc-300">
                            Show site in client portal
                        </label>
                        <x-input wire:model.live="settingsForm.patrol_reminder_minutes" label="Patrol reminder (minutes before due)" type="number" min="0" max="240" />
                        <x-button type="submit">Save settings</x-button>
                    </form>
                </x-form-card>
            </div>
        @endif

        @if ($activeTab === 'contacts')
            <div class="space-y-4">
                <div>
                    <x-section-card title="Emergency contacts" description="People to call during incidents at this site" compact flush>
                        <x-slot:actions>
                            @can('update', $site)
                                <x-button size="sm" wire:click="openRecordEditor('contact')">Add contact</x-button>
                            @endcan
                        </x-slot:actions>

                        <x-data-table>
                            <x-table.head>
                                <tr>
                                    <x-table.th>Name</x-table.th>
                                    <x-table.th responsive="md">Role</x-table.th>
                                    <x-table.th>Phone</x-table.th>
                                    <x-table.th responsive="lg">Priority</x-table.th>
                                    <x-table.th align="right" class="w-24"></x-table.th>
                                </tr>
                            </x-table.head>
                            <tbody>
                                @forelse ($site->emergencyContacts as $contact)
                                    <tr class="table-row-hover" wire:key="contact-{{ $contact->id }}">
                                        <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $contact->name }}</x-table.td>
                                        <x-table.td responsive="md" muted>{{ $contact->role ?: '—' }}</x-table.td>
                                        <x-table.td><a class="table-action" href="tel:{{ $contact->phone }}">{{ $contact->phone }}</a></x-table.td>
                                        <x-table.td responsive="lg" muted class="tabular-nums">{{ $contact->priority }}</x-table.td>
                                        <x-table.td align="right">
                                            <div class="table-inline-actions justify-end">
                                                <button type="button" wire:click="editContact({{ $contact->id }})" class="table-action">Edit</button>
                                                <button type="button" wire:click="deleteContact({{ $contact->id }})" wire:confirm="Remove this contact?" class="table-action text-red-600">Remove</button>
                                            </div>
                                        </x-table.td>
                                    </tr>
                                @empty
                                    <x-table.empty colspan="5">
                                        <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No contacts.</span> Add emergency contacts for this site.</p>
                                    </x-table.empty>
                                @endforelse
                            </tbody>
                        </x-data-table>
                    </x-section-card>

                    @if ($recordEditor === 'contact')
                        <x-site-record-editor name="contact" :title="$editingContactId ? 'Edit contact' : 'Add contact'" action="saveContact"
                            :submit-label="$editingContactId ? 'Save changes' : 'Add contact'">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-input wire:model="contactForm.name" label="Name" />
                                <x-input wire:model="contactForm.role" label="Role" />
                                <x-input wire:model="contactForm.phone" label="Phone" type="tel" />
                                <x-input wire:model="contactForm.email" label="Email" type="email" />
                                <x-input wire:model="contactForm.priority" label="Priority" hint="1 is the highest priority." type="number" min="1" max="10" />
                            </div>
                        </x-site-record-editor>
                    @endif
                </div>

                <div>
                    <x-section-card title="Notes" description="Internal history for this site" compact flush>
                        <x-slot:actions>
                            @can('update', $site)
                                <x-button size="sm" wire:click="openRecordEditor('note')">Add note</x-button>
                            @endcan
                        </x-slot:actions>

                        @forelse ($site->notes as $note)
                            <div class="list-row-start" wire:key="note-{{ $note->id }}">
                                <div class="min-w-0 flex-1">
                                    <p class="whitespace-pre-wrap text-sm text-zinc-800 dark:text-zinc-200">{{ $note->body }}</p>
                                    <p class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $note->author?->name ?? 'System' }} · <span class="tabular-nums">{{ $note->created_at->format('M j, Y g:i A') }}</span>
                                        @if ($note->is_internal)
                                            · <span class="font-medium text-zinc-600 dark:text-zinc-300">Internal</span>
                                        @endif
                                    </p>
                                </div>
                                <div class="table-inline-actions shrink-0">
                                    <button type="button" wire:click="editNote({{ $note->id }})" class="table-action">Edit</button>
                                    <button type="button" wire:click="deleteNote({{ $note->id }})" wire:confirm="Delete this note?" class="table-action text-red-600">Delete</button>
                                </div>
                            </div>
                        @empty
                            <div class="p-3">
                                <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No notes.</span> Add internal notes about this site.</p>
                            </div>
                        @endforelse
                    </x-section-card>

                    @if ($recordEditor === 'note')
                        <x-site-record-editor name="note" :title="$editingNoteId ? 'Edit note' : 'Add note'" action="addNote"
                            :submit-label="$editingNoteId ? 'Save changes' : 'Add note'">
                            <x-textarea wire:model="noteForm.body" label="Note" rows="5" />
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                <input type="checkbox" wire:model="noteForm.is_internal" class="rounded border-zinc-300">
                                Internal only
                            </label>
                        </x-site-record-editor>
                    @endif
                </div>
            </div>
        @endif

        @if ($activeTab === 'kpis')
            <div>
                <x-section-card title="SLA & checklist targets" description="Compliance metrics tracked for this site" compact flush>
                    <x-slot:actions>
                        @can('update', $site)
                            <x-button size="sm" wire:click="openRecordEditor('checklist')">Add SLA target</x-button>
                        @endcan
                    </x-slot:actions>

                    <x-data-table>
                        <x-table.head>
                            <tr>
                                <x-table.th>Metric</x-table.th>
                                <x-table.th responsive="md">Target</x-table.th>
                                <x-table.th responsive="md">Frequency</x-table.th>
                                <x-table.th responsive="lg">Grace (min)</x-table.th>
                                <x-table.th>Status</x-table.th>
                                <x-table.th align="right" class="w-24"></x-table.th>
                            </tr>
                        </x-table.head>
                        <tbody>
                            @forelse ($site->slaRequirements as $sla)
                                <tr class="table-row-hover" wire:key="sla-{{ $sla->id }}">
                                    <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $sla->metric }}</x-table.td>
                                    <x-table.td responsive="md" muted>{{ $sla->target_value }}</x-table.td>
                                    <x-table.td responsive="md" muted>{{ ucfirst($sla->frequency) }}</x-table.td>
                                    <x-table.td responsive="lg" muted class="tabular-nums">{{ $sla->grace_minutes }}</x-table.td>
                                    <x-table.td><x-badge :status="$sla->is_active ? 'active' : 'inactive'" /></x-table.td>
                                    <x-table.td align="right">
                                        <div class="table-inline-actions justify-end">
                                            <button type="button" wire:click="editChecklist({{ $sla->id }})" class="table-action">Edit</button>
                                            <button type="button" wire:click="deleteChecklist({{ $sla->id }})" wire:confirm="Delete this checklist item?" class="table-action text-red-600">Delete</button>
                                        </div>
                                    </x-table.td>
                                </tr>
                            @empty
                                <x-table.empty colspan="6">
                                    <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No SLA targets.</span> Add checklist items to define compliance targets for this site.</p>
                                </x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>

                @if ($recordEditor === 'checklist')
                    <x-site-record-editor name="checklist" :title="$editingChecklistId ? 'Edit SLA target' : 'Add SLA target'" action="addChecklist"
                        :submit-label="$editingChecklistId ? 'Save changes' : 'Add SLA target'">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-input wire:model="checklistForm.metric" label="Metric" placeholder="e.g. Patrol completion rate" />
                            <x-input wire:model="checklistForm.target_value" label="Target value" placeholder="e.g. 95%" />
                            <x-select wire:model="checklistForm.frequency" label="Frequency">
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                            </x-select>
                            <x-input wire:model="checklistForm.grace_minutes" label="Grace period (minutes)" type="number" min="0" />
                        </div>
                    </x-site-record-editor>
                @endif
            </div>
        @endif

        @if ($activeTab === 'post_orders')
            <div class="space-y-4">
                <div>
                    <x-section-card title="Posts" description="Guard positions at this site" compact flush>
                        <x-slot:actions>
                            @can('update', $site)
                                <x-button size="sm" wire:click="openRecordEditor('post')">Add post</x-button>
                            @endcan
                        </x-slot:actions>

                        <x-data-table>
                            <x-table.head>
                                <tr>
                                    <x-table.th>Post</x-table.th>
                                    <x-table.th responsive="md">Guards</x-table.th>
                                    <x-table.th>Status</x-table.th>
                                    <x-table.th align="right" class="w-24"></x-table.th>
                                </tr>
                            </x-table.head>
                            <tbody>
                                @forelse ($site->posts as $post)
                                    <tr class="table-row-hover" wire:key="post-{{ $post->id }}">
                                        <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $post->name }}</x-table.td>
                                        <x-table.td responsive="md" muted class="tabular-nums">{{ $post->required_guards }}</x-table.td>
                                        <x-table.td><x-badge :status="$post->status" /></x-table.td>
                                        <x-table.td align="right">
                                            <div class="table-inline-actions justify-end">
                                                <button type="button" wire:click="editPost({{ $post->id }})" class="table-action">Edit</button>
                                                <button type="button" wire:click="deletePost({{ $post->id }})" wire:confirm="Delete this post?" class="table-action text-red-600">Delete</button>
                                            </div>
                                        </x-table.td>
                                    </tr>
                                @empty
                                    <x-table.empty colspan="4">
                                        <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No posts.</span> Add guard posts for this site.</p>
                                    </x-table.empty>
                                @endforelse
                            </tbody>
                        </x-data-table>
                    </x-section-card>

                    @if ($recordEditor === 'post')
                        <x-site-record-editor name="post" :title="$editingPostId ? 'Edit post' : 'Add post'" action="addPost"
                            :submit-label="$editingPostId ? 'Save changes' : 'Add post'">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-input wire:model="postForm.name" label="Post name" class="sm:col-span-2" />
                                <x-input wire:model="postForm.required_guards" label="Required guards" type="number" min="1" />
                                <x-select wire:model="postForm.status" label="Status">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </x-select>
                                <x-textarea wire:model="postForm.description" label="Description" rows="2" class="sm:col-span-2" />
                            </div>
                        </x-site-record-editor>
                    @endif
                </div>

                <div>
                    <x-section-card title="Post orders" description="Standing instructions for guards" compact flush>
                        <x-slot:actions>
                            @can('update', $site)
                                <x-button size="sm" wire:click="openRecordEditor('post-order')">Add post order</x-button>
                            @endcan
                        </x-slot:actions>

                        <x-data-table>
                            <x-table.head>
                                <tr>
                                    <x-table.th>Title</x-table.th>
                                    <x-table.th responsive="md">Post</x-table.th>
                                    <x-table.th>Active</x-table.th>
                                    <x-table.th align="right" class="w-24"></x-table.th>
                                </tr>
                            </x-table.head>
                            <tbody>
                                @forelse ($site->postOrders as $order)
                                    <tr class="table-row-hover" wire:key="order-{{ $order->id }}">
                                        <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $order->title }}</x-table.td>
                                        <x-table.td responsive="md" muted>{{ $order->sitePost?->name ?? 'Site-wide' }}</x-table.td>
                                        <x-table.td>
                                            <x-badge :status="$order->is_active ? 'active' : 'inactive'" />
                                        </x-table.td>
                                        <x-table.td align="right">
                                            <div class="table-inline-actions justify-end">
                                                <button type="button" wire:click="editPostOrder({{ $order->id }})" class="table-action">Edit</button>
                                                <button type="button" wire:click="deletePostOrder({{ $order->id }})" wire:confirm="Delete this post order?" class="table-action text-red-600">Delete</button>
                                            </div>
                                        </x-table.td>
                                    </tr>
                                @empty
                                    <x-table.empty colspan="4">
                                        <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No post orders.</span> Add standing orders for guards at this site.</p>
                                    </x-table.empty>
                                @endforelse
                            </tbody>
                        </x-data-table>
                    </x-section-card>

                    @if ($recordEditor === 'post-order')
                        <x-site-record-editor name="post-order" :title="$editingPostOrderId ? 'Edit post order' : 'Add post order'" action="addPostOrder"
                            :submit-label="$editingPostOrderId ? 'Save changes' : 'Add post order'">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-select wire:model="postOrderForm.site_post_id" label="Post (optional)">
                                    <option value="">Site-wide</option>
                                    @foreach ($site->posts as $post)
                                        <option value="{{ $post->id }}">{{ $post->name }}</option>
                                    @endforeach
                                </x-select>
                                <x-input wire:model="postOrderForm.title" label="Title" />
                                <x-textarea wire:model="postOrderForm.instructions" label="Instructions" rows="4" class="sm:col-span-2" />
                                <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                    <input type="checkbox" wire:model="postOrderForm.is_active" class="rounded border-zinc-300">
                                    Active
                                </label>
                            </div>
                        </x-site-record-editor>
                    @endif
                </div>
            </div>
        @endif

        @if ($activeTab === 'files')
            <div>
                <x-section-card title="Files" description="SOPs, permits, and site documents" compact flush>
                    <x-slot:actions>
                        @can('update', $site)
                            <x-button size="sm" wire:click="openRecordEditor('file')">Upload file</x-button>
                        @endcan
                    </x-slot:actions>

                    <x-data-table>
                        <x-table.head>
                            <tr>
                                <x-table.th>Title</x-table.th>
                                <x-table.th responsive="md">Type</x-table.th>
                                <x-table.th responsive="lg">Expires</x-table.th>
                                <x-table.th>Portal</x-table.th>
                                <x-table.th align="right" class="w-24"></x-table.th>
                            </tr>
                        </x-table.head>
                        <tbody>
                            @forelse ($site->documents as $document)
                                <tr class="table-row-hover" wire:key="doc-{{ $document->id }}">
                                    <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $document->title }}</x-table.td>
                                    <x-table.td responsive="md" muted>{{ $documentTypes[$document->document_type] ?? $document->document_type }}</x-table.td>
                                    <x-table.td responsive="lg" muted class="tabular-nums">{{ $document->expires_on?->format('M j, Y') ?? '—' }}</x-table.td>
                                    <x-table.td>
                                        @if ($document->client_visible)
                                            <span class="text-xs font-medium text-emerald-700 dark:text-emerald-400">Visible</span>
                                        @else
                                            <span class="text-xs text-zinc-400">Internal</span>
                                        @endif
                                    </x-table.td>
                                    <x-table.td align="right">
                                        <div class="table-inline-actions justify-end">
                                            <a href="{{ route('files.site-document', $document) }}" class="table-action">Download</a>
                                            <button type="button" wire:click="deleteDocument({{ $document->id }})" wire:confirm="Delete this file?" class="table-action text-red-600">Delete</button>
                                        </div>
                                    </x-table.td>
                                </tr>
                            @empty
                                <x-table.empty colspan="5">
                                    <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No files.</span> Upload SOPs, permits, and site documents.</p>
                                </x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>

                @if ($recordEditor === 'file')
                    <x-site-record-editor name="file" title="Upload file" action="uploadDocument"
                        submit-label="Upload file" upload-target="documentFile" :submit-disabled="!$documentFile">
                        <x-input wire:model="documentForm.title" label="Document title" />
                        <x-select wire:model="documentForm.document_type" label="Document type">
                            @foreach ($documentTypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-select>
                        <x-input wire:model="documentForm.expires_on" label="Expires on" type="date" />
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" wire:model="documentForm.client_visible" class="rounded border-zinc-300">
                            Visible in client portal
                        </label>
                        <x-input wire:model="documentFile" type="file" label="Document" hint="Maximum file size 10 MB." required />
                        <p wire:loading wire:target="documentFile" role="status" class="text-sm text-zinc-500 dark:text-zinc-400">Uploading file…</p>
                    </x-site-record-editor>
                @endif
            </div>
        @endif

        @if ($activeTab === 'tasks')
            <div>
                <x-section-card title="Checkpoint tasks" description="Prompts guards answer at checkpoints" compact flush>
                    <x-slot:actions>
                        @can('update', $site)
                            <x-button size="sm" wire:click="openRecordEditor('task')" :disabled="$checkpoints->isEmpty()">Add task</x-button>
                        @endcan
                    </x-slot:actions>

                    <x-data-table>
                        <x-table.head>
                            <tr>
                                <x-table.th>Task</x-table.th>
                                <x-table.th responsive="md">Tour / tag</x-table.th>
                                <x-table.th responsive="lg">Response</x-table.th>
                                <x-table.th>Required</x-table.th>
                                <x-table.th align="right" class="w-24"></x-table.th>
                            </tr>
                        </x-table.head>
                        <tbody>
                            @forelse ($tasks as $task)
                                <tr class="table-row-hover" wire:key="task-{{ $task->id }}">
                                    <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $task->title }}</x-table.td>
                                    <x-table.td responsive="md" muted>
                                        {{ $task->checkpoint?->route?->name }} / {{ $task->checkpoint?->name }}
                                    </x-table.td>
                                    <x-table.td responsive="lg" muted>{{ str_replace('_', ' ', $task->response_type) }}</x-table.td>
                                    <x-table.td>{{ $task->is_required ? 'Yes' : 'No' }}</x-table.td>
                                    <x-table.td align="right">
                                        <div class="table-inline-actions justify-end">
                                            <button type="button" wire:click="editTask({{ $task->id }})" class="table-action">Edit</button>
                                            <button type="button" wire:click="deleteTask({{ $task->id }})" wire:confirm="Delete this task?" class="table-action text-red-600">Delete</button>
                                        </div>
                                    </x-table.td>
                                </tr>
                            @empty
                                <x-table.empty colspan="5">
                                    <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No tasks.</span> {{ $checkpoints->isEmpty() ? 'Add a checkpoint before creating a task.' : 'Add a task to collect responses during patrols.' }}</p>
                                </x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>

                @if ($recordEditor === 'task')
                    <x-site-record-editor name="task" :title="$editingTaskId ? 'Edit task' : 'Add task'" action="addTask"
                        :submit-label="$editingTaskId ? 'Save changes' : 'Add task'">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-select wire:model="taskForm.patrol_checkpoint_id" label="Checkpoint">
                                <option value="">Select checkpoint…</option>
                                @foreach ($checkpoints as $checkpoint)
                                    <option value="{{ $checkpoint->id }}">{{ $checkpoint->route?->name }} — {{ $checkpoint->name }}</option>
                                @endforeach
                            </x-select>
                            <x-input wire:model="taskForm.title" label="Task title" />
                            <x-select wire:model="taskForm.response_type" label="Response type">
                                <option value="yes_no">Yes / No</option>
                                <option value="text">Text</option>
                                <option value="number">Number</option>
                                <option value="photo">Photo</option>
                            </x-select>
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                <input type="checkbox" wire:model="taskForm.is_required" class="rounded border-zinc-300">
                                Required
                            </label>
                        </div>
                    </x-site-record-editor>
                @endif
            </div>

            <x-section-card title="Recent submissions" description="Latest checkpoint task responses" class="mt-4">
                <x-data-table>
                    <x-table.head>
                        <tr>
                            <x-table.th>Task</x-table.th>
                            <x-table.th>Guard</x-table.th>
                            <x-table.th>Response</x-table.th>
                            <x-table.th responsive="md">Notes</x-table.th>
                            <x-table.th responsive="lg">When</x-table.th>
                        </tr>
                    </x-table.head>
                    <tbody>
                        @forelse ($taskSubmissions as $submission)
                            <tr class="table-row-hover" wire:key="site-sub-{{ $submission->id }}">
                                <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $submission->task?->title ?? '—' }}</x-table.td>
                                <x-table.td muted>{{ $submission->scan?->assignedGuard?->full_name ?? '—' }}</x-table.td>
                                <x-table.td>{{ is_array($submission->response) ? json_encode($submission->response) : ($submission->response ?: '—') }}</x-table.td>
                                <x-table.td responsive="md" muted>{{ $submission->notes ?: '—' }}</x-table.td>
                                <x-table.td responsive="lg" muted class="tabular-nums">{{ $submission->created_at?->format('M j, H:i') }}</x-table.td>
                            </tr>
                        @empty
                            <x-table.empty colspan="5">
                                <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No submissions yet.</span> Responses from checkpoint tasks will appear here.</p>
                            </x-table.empty>
                        @endforelse
                    </tbody>
                </x-data-table>
            </x-section-card>
        @endif

        @if ($activeTab === 'tour-plans')
            <livewire:sites.tour-plans :site="$site" :key="'tour-plans-'.$site->id" />
        @endif

        @if ($activeTab === 'checkpoints')
            <div class="space-y-4">
                <x-section-card title="Checkpoints" compact>
                    <x-slot:actions>
                        @can('update', $site)
                            <x-button size="sm" variant="secondary" wire:click="openCheckpointImport"
                                :disabled="$site->patrolRoutes->isEmpty()" aria-label="Import checkpoints">
                                <span class="hidden sm:inline">Import checkpoints</span>
                                <span class="sm:hidden">Import CSV</span>
                            </x-button>
                            <x-button size="sm" wire:click="openCheckpointForm" :disabled="$site->patrolRoutes->isEmpty()">Add checkpoint</x-button>
                        @endcan
                    </x-slot:actions>

                    <x-data-table>
                        <x-table.head>
                            <tr>
                                <x-table.th>Checkpoint</x-table.th>
                                <x-table.th responsive="md">QR / NFC code</x-table.th>
                                <x-table.th>Reader tags</x-table.th>
                                <x-table.th responsive="lg">Patrol route</x-table.th>
                                <x-table.th>Seq</x-table.th>
                                <x-table.th responsive="lg">GPS</x-table.th>
                                <x-table.th align="right" class="w-24"></x-table.th>
                            </tr>
                        </x-table.head>
                        <tbody>
                            @forelse ($checkpoints as $checkpoint)
                                <tr class="table-row-hover" wire:key="tag-{{ $checkpoint->id }}">
                                    <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $checkpoint->name }}</x-table.td>
                                    <x-table.td responsive="md" muted>{{ $checkpoint->code }}</x-table.td>
                                    <x-table.td muted>
                                        @forelse ($readerMappings->get($checkpoint->id, collect()) as $mapping)
                                            <div class="flex flex-wrap items-center gap-x-2">
                                                <span><span class="font-mono">{{ $mapping->external_id }}</span> · {{ $mapping->name }}</span>
                                                @can('update', $site)
                                                    <button type="button" class="table-action-danger" wire:click="removeReaderMapping({{ $mapping->id }})"
                                                        wire:confirm="Remove this reader tag mapping?" aria-label="Remove tag {{ $mapping->external_id }}">Remove</button>
                                                @endcan
                                            </div>
                                        @empty
                                            —
                                        @endforelse
                                    </x-table.td>
                                    <x-table.td responsive="lg" muted>{{ $checkpoint->route?->name }}</x-table.td>
                                    <x-table.td muted class="tabular-nums">{{ $checkpoint->sequence }}</x-table.td>
                                    <x-table.td responsive="lg" muted class="tabular-nums">
                                        @if ($checkpoint->latitude !== null && $checkpoint->longitude !== null)
                                            {{ number_format($checkpoint->latitude, 5) }}, {{ number_format($checkpoint->longitude, 5) }}
                                        @else
                                            —
                                        @endif
                                    </x-table.td>
                                    <x-table.td align="right">
                                        <div class="table-inline-actions justify-end">
                                            <button type="button" wire:click="editTourTag({{ $checkpoint->id }})" class="table-action">Edit</button>
                                            <button type="button" wire:click="deleteTourTag({{ $checkpoint->id }})" wire:confirm="Permanently delete {{ $checkpoint->name }}? Its scans and tasks will be deleted, and it will be unlinked from tour plans and readers." class="table-action-danger">Delete</button>
                                        </div>
                                    </x-table.td>
                                </tr>
                            @empty
                                <x-table.empty colspan="7">
                                    <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No checkpoints.</span> {{ $site->patrolRoutes->isEmpty() ? 'Create a patrol route to get started.' : 'Add a checkpoint or import a CSV.' }}</p>
                                </x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>

                @if ($checkpointReaders->isNotEmpty())
                    <x-section-card title="Map an RFID tag" compact>
                        <form wire:submit="saveReaderMapping" class="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <x-select wire:model="readerForm.checkpoint_id" label="Checkpoint" required>
                                <option value="">Select checkpoint</option>
                                @foreach ($checkpoints as $checkpoint)
                                    <option value="{{ $checkpoint->id }}">{{ $checkpoint->route?->name }} · {{ $checkpoint->name }}</option>
                                @endforeach
                            </x-select>
                            <x-select wire:model="readerForm.reader_id" label="Patrol reader" required>
                                <option value="">Select reader</option>
                                @foreach ($checkpointReaders as $reader)
                                    <option value="{{ $reader->id }}">{{ $reader->name }} · {{ $reader->reader_number }}</option>
                                @endforeach
                            </x-select>
                            <x-input wire:model="readerForm.tag" label="RFID tag ID" maxlength="100" required />
                            <div><x-button size="sm" type="submit">Save mapping</x-button></div>
                        </form>
                    </x-section-card>
                @endif

                @if ($checkpointFormOpen)
                    <div wire:key="checkpoint-form-dialog" x-data x-trap.inert.noscroll="true" @keydown.escape.stop="$wire.closeCheckpointForm()">
                        <x-modal :title="$editingTourTagId ? 'Edit checkpoint' : 'Add checkpoint'" close-method="closeCheckpointForm">
                            <form wire:submit="addTourTag" class="space-y-4">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-select wire:model="tagForm.patrol_route_id" label="Patrol route" required>
                                        <option value="">Select route…</option>
                                        @foreach ($site->patrolRoutes as $route)
                                            <option value="{{ $route->id }}">{{ $route->name }}</option>
                                        @endforeach
                                    </x-select>
                                    <x-input wire:model="tagForm.name" label="Checkpoint name" maxlength="255" required />
                                    <x-input wire:model="tagForm.code" label="QR/NFC code" maxlength="80" required />
                                    <x-input wire:model="tagForm.sequence" label="Sequence" type="number" min="1" required />
                                </div>

                                <x-textarea wire:model="tagForm.instructions" label="Instructions (optional)" rows="2" maxlength="1000" />

                                <details class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800"
                                    @if (filled($tagForm['latitude']) || filled($tagForm['longitude']) || $errors->hasAny(['tagForm.latitude', 'tagForm.longitude'])) open @endif>
                                    <summary class="cursor-pointer text-sm font-medium">GPS coordinates (optional)</summary>
                                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                        <x-input wire:model="tagForm.latitude" label="Latitude" type="number" min="-90" max="90" step="any" />
                                        <x-input wire:model="tagForm.longitude" label="Longitude" type="number" min="-180" max="180" step="any" />
                                    </div>
                                </details>

                                <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                                    <x-button variant="secondary" wire:click="closeCheckpointForm">Cancel</x-button>
                                    <x-button type="submit">{{ $editingTourTagId ? 'Save changes' : 'Add checkpoint' }}</x-button>
                                </div>
                            </form>
                        </x-modal>
                    </div>
                @endif

                @if ($checkpointImportOpen)
                    <div wire:key="checkpoint-import-dialog" x-data x-trap.inert.noscroll="true" @keydown.escape.stop="$wire.closeCheckpointImport()">
                        <x-modal title="Import checkpoints" width="md" close-method="closeCheckpointImport">
                            <form wire:submit="importCheckpoints" class="space-y-4">
                                <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800">
                                    <a class="table-action font-medium" download="checkpoints-template.csv"
                                        href="data:text/csv;charset=utf-8,name%2Ccode%2Csequence%2Clatitude%2Clongitude%2Cinstructions%0D%0AFront%20Gate%2CEXAMPLE-QR-001%2C%2C%2C%2C%0D%0A">Download CSV template</a>
                                    <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                                        Replace the example row with your checkpoints. Only <code>name</code> and <code>code</code> are required.
                                    </p>
                                </div>

                                <x-select wire:model="checkpointImportRouteId" label="Patrol route" required>
                                    <option value="">Select route…</option>
                                    @foreach ($site->patrolRoutes as $route)
                                        <option value="{{ $route->id }}">{{ $route->name }}</option>
                                    @endforeach
                                </x-select>
                                <x-input wire:model="checkpointImportFile" label="CSV file" type="file" accept=".csv,text/csv"
                                    hint="Up to 500 checkpoints and 1 MB." required />
                                <p wire:loading wire:target="checkpointImportFile" class="text-sm text-zinc-500 dark:text-zinc-400" role="status">Uploading CSV…</p>

                                <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                                    <x-button variant="secondary" wire:click="closeCheckpointImport">Cancel</x-button>
                                    <x-button type="submit" loading-text="Importing…" :disabled="!$checkpointImportFile">Import CSV</x-button>
                                </div>
                            </form>
                        </x-modal>
                    </div>
                @endif

            </div>
        @endif

        @if ($activeTab === 'tours')
            <div class="space-y-4">
                <x-section-card title="Site map" compact flush wire:key="geofence-map-{{ $site->id }}">
                    <x-slot:actions>
                        <x-button size="sm" variant="secondary" wire:click="setTab('checkpoints')">Checkpoints</x-button>
                        @can('update', $site)
                            <x-button size="sm" wire:click="openGeofenceDialog" aria-label="Geofence settings">
                                <span class="hidden sm:inline">Geofence settings</span><span class="sm:hidden">Settings</span>
                            </x-button>
                        @endcan
                    </x-slot:actions>

                    @if ($mapMarkers || $checkpointMapMarkers)
                        <x-map
                            id="site-geofence-map-{{ $site->id }}"
                            height="clamp(320px, 58vh, 580px)"
                            :lat="$mapCenter['lat']"
                            :lng="$mapCenter['lng']"
                            :zoom="18"
                            :max-fit-zoom="18"
                            :markers="[...$mapMarkers, ...$checkpointMapMarkers]"
                            :circles="$mapMarkers ? [[
                                'lat' => $mapCenter['lat'],
                                'lng' => $mapCenter['lng'],
                                'radius' => $site->geofence_radius_meters ?? 150,
                                'color' => '#1d4ed8',
                            ]] : []"
                            data-map-fit-control
                        />
                        <x-slot:footer>
                            <ul aria-label="Map legend" class="site-map-legend">
                                @if ($mapMarkers)
                                    <li><span class="site-map-marker site-map-marker--property"><x-nav-icon name="clients" /></span> Property</li>
                                    <li><span class="site-map-geofence-key" aria-hidden="true"></span> Geofence · {{ $site->geofence_radius_meters ?? 150 }} m</li>
                                @endif
                                <li><span class="site-map-marker site-map-marker--checkpoint" aria-hidden="true">#</span> {{ count($checkpointMapMarkers) }} of {{ $checkpoints->count() }} checkpoints mapped</li>
                            </ul>
                            @if (!$mapMarkers)
                                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">Add the property coordinates to show its location and geofence.</p>
                            @endif
                        </x-slot:footer>
                    @else
                        <div class="p-4">
                            <x-empty-state compact title="No coordinates to map" description="Set the property coordinates in Geofence settings or add GPS coordinates to a checkpoint." />
                        </div>
                    @endif
                </x-section-card>

                @if ($geofenceDialogOpen)
                    <div wire:key="geofence-settings-dialog" x-data x-trap.inert.noscroll="true" @keydown.escape.stop="$wire.closeGeofenceDialog()">
                        <x-modal title="Geofence settings" close-method="closeGeofenceDialog">
                            <form wire:submit="saveGeofence" class="space-y-4">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-input wire:model="geofenceForm.latitude" label="Latitude" type="number" min="-90" max="90" step="any" />
                                    <x-input wire:model="geofenceForm.longitude" label="Longitude" type="number" min="-180" max="180" step="any" />
                                    <x-input wire:model="geofenceForm.geofence_radius_meters" label="Radius (meters)" type="number" min="10" max="5000" required />
                                </div>
                                <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                                    <x-button variant="secondary" wire:click="closeGeofenceDialog">Cancel</x-button>
                                    <x-button type="submit">Save geofence</x-button>
                                </div>
                            </form>
                        </x-modal>
                    </div>
                @endif
            </div>
        @endif

        @if ($activeTab === 'reports')
            <div class="space-y-4" x-data="{ reportPanel: @js(auth()->user()->can('reports.approve') ? 'patrol' : 'settings') }">
                @can('reports.approve')
                    <x-section-card title="Reports" compact flush>
                        <x-slot:actions>
                            <x-button size="sm" variant="secondary" x-show="reportPanel === 'patrol'" @click="reportPanel = 'settings'">Report settings</x-button>
                            <x-button size="sm" variant="secondary" x-show="reportPanel === 'settings'" x-cloak @click="reportPanel = 'patrol'">Back to patrol reports</x-button>
                        </x-slot:actions>
                    </x-section-card>
                    <div x-show="reportPanel === 'patrol'">
                        <livewire:reports.patrol-reports :site-scope-id="$site->id" :key="'site-patrol-reports-'.$site->id" />
                    </div>
                @endcan

                <div class="space-y-4" x-show="reportPanel === 'settings'" @can('reports.approve') x-cloak @endcan>
                    <div>
                        <x-section-card title="Assigned report templates" description="Templates guards can submit at this site" compact flush>
                            <x-slot:actions>
                                @can('update', $site)
                                    <x-button size="sm" wire:click="openRecordEditor('report-template')" :disabled="$reportTemplates->isEmpty()">Assign template</x-button>
                                @endcan
                            </x-slot:actions>

                            <x-data-table>
                                <x-table.head>
                                    <tr>
                                        <x-table.th>Template</x-table.th>
                                        <x-table.th responsive="md">Post</x-table.th>
                                        <x-table.th align="right" class="w-20"></x-table.th>
                                    </tr>
                                </x-table.head>
                                <tbody>
                                    @forelse ($site->reportAssignments as $assignment)
                                        <tr class="table-row-hover" wire:key="assign-report-{{ $assignment->id }}">
                                            <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $assignment->template?->name ?? 'Template' }}</x-table.td>
                                            <x-table.td responsive="md" muted>{{ $assignment->sitePost?->name ?? 'Site-wide' }}</x-table.td>
                                            <x-table.td align="right">
                                                <div class="table-inline-actions justify-end">
                                                    <button type="button" wire:click="removeReportAssignment({{ $assignment->id }})" wire:confirm="Remove this assignment?" class="table-action text-red-600">Remove</button>
                                                </div>
                                            </x-table.td>
                                        </tr>
                                    @empty
                                        <x-table.empty colspan="3">
                                            <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No reports assigned.</span> Assign report templates to this site.</p>
                                        </x-table.empty>
                                    @endforelse
                                </tbody>
                            </x-data-table>
                        </x-section-card>

                        @if ($recordEditor === 'report-template')
                            <x-site-record-editor name="report-template" title="Assign template" action="assignReport"
                                submit-label="Assign template">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-select wire:model="reportAssignForm.report_template_id" label="Report template">
                                        <option value="">Select template…</option>
                                        @foreach ($reportTemplates as $template)
                                            <option value="{{ $template->id }}">{{ $template->name }}</option>
                                        @endforeach
                                    </x-select>
                                    <x-select wire:model="reportAssignForm.site_post_id" label="Post (optional)">
                                        <option value="">Site-wide</option>
                                        @foreach ($site->posts as $post)
                                            <option value="{{ $post->id }}">{{ $post->name }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                            </x-site-record-editor>
                        @endif
                    </div>

                    <div>
                        <x-section-card title="Email report schedules" description="Automated reports sent for this site" compact flush>
                            <x-slot:actions>
                                @can('update', $site)
                                    <x-button size="sm" wire:click="openRecordEditor('report-schedule')">Add schedule</x-button>
                                @endcan
                            </x-slot:actions>

                            <x-data-table>
                                <x-table.head>
                                    <tr>
                                        <x-table.th>Report</x-table.th>
                                        <x-table.th responsive="md">Frequency</x-table.th>
                                        <x-table.th responsive="lg">Recipients</x-table.th>
                                        <x-table.th>Status</x-table.th>
                                        <x-table.th align="right" class="w-20"></x-table.th>
                                    </tr>
                                </x-table.head>
                                <tbody>
                                    @forelse ($site->reportSchedules as $schedule)
                                        <tr class="table-row-hover" wire:key="schedule-{{ $schedule->id }}">
                                            <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $reportTypes[$schedule->report_type] ?? $schedule->report_type }}</x-table.td>
                                            <x-table.td responsive="md" muted>{{ ucfirst($schedule->frequency) }}</x-table.td>
                                            <x-table.td responsive="lg" muted>{{ implode(', ', $schedule->recipients ?? []) }}</x-table.td>
                                            <x-table.td><x-badge :status="$schedule->is_active ? 'active' : 'inactive'" /></x-table.td>
                                            <x-table.td align="right">
                                                <div class="table-inline-actions justify-end">
                                                    <button type="button" wire:click="deleteReportSchedule({{ $schedule->id }})" wire:confirm="Delete this schedule?" class="table-action text-red-600">Delete</button>
                                                </div>
                                            </x-table.td>
                                        </tr>
                                    @empty
                                        <x-table.empty colspan="5">
                                            <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No schedules.</span> Set up automated email reports for this site.</p>
                                        </x-table.empty>
                                    @endforelse
                                </tbody>
                            </x-data-table>
                        </x-section-card>

                        @if ($recordEditor === 'report-schedule')
                            <x-site-record-editor name="report-schedule" title="Add schedule" action="addReportSchedule"
                                submit-label="Add schedule">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-select wire:model="reportForm.report_type" label="Report type">
                                        @foreach ($reportTypes as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </x-select>
                                    <x-select wire:model="reportForm.frequency" label="Frequency">
                                        @foreach ($frequencies as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </x-select>
                                    <x-input wire:model="reportForm.recipients" label="Recipients" class="sm:col-span-2" hint="Separate email addresses with commas." placeholder="ops@client.com, manager@client.com" />
                                    <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                        <input type="checkbox" wire:model="reportForm.is_active" class="rounded border-zinc-300">
                                        Active
                                    </label>
                                </div>
                            </x-site-record-editor>
                        @endif
                    </div>
                </div>
            </div>
        @endif
        </x-profile-layout>
    </x-page-shell>
</div>
