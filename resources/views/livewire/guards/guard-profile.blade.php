<div class="guard-profile-page">
    @error('clientCommunication')
        <p class="p-3 text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>
    @enderror
    <x-page-shell
        :compact="$activeTab === 'overview'"
        :title="$guard->full_name"
        :description="$guard->employee_number ? 'Employee #'.$guard->employee_number : 'Guard profile'"
    >
        <x-slot:actions>
            @if ($idCardEligibility['can_download'])
                <x-button variant="secondary" :href="route('guards.show', $guard).'#guard-id-card'">View ID card</x-button>
            @else
                <x-button variant="secondary" :href="route('guards.show', $guard).'#guard-verification'">Review verification</x-button>
            @endif
            <x-button variant="secondary" :href="route('guards.index')">Back</x-button>
        </x-slot:actions>

        <x-flash-status type="success" />

        @error('verification')
            <div class="alert-banner border-amber-200/90 bg-amber-50 text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100">
                <p class="text-sm font-medium">{{ $message }}</p>
            </div>
        @enderror

        <x-profile-meta :items="array_filter([
            ['type' => 'badge', 'value' => $guard->status],
            ['type' => 'badge', 'value' => $guard->verification_status],
            ['type' => 'text', 'value' => $guard->dutyTypeLabel()],
            $guard->branch ? ['type' => 'text', 'value' => $guard->branch->name] : null,
            $guard->rank ? ['type' => 'text', 'value' => $guard->rank] : null,
        ])" />

        <x-profile-layout :tabs="$profileTabs" :active="$activeTab">

        @if ($activeTab === 'overview')
            <div class="profile-overview space-y-3">
                <x-section-card title="Last 7 days" compact flush>
                    <div class="overview-stat-grid">
                        <x-stat-card compact label="Shifts completed" :value="$stats['shifts_completed']" icon="schedules" />
                        <x-stat-card compact label="Hours worked" :value="$stats['hours_worked']" icon="schedules" tone="info" />
                        <x-stat-card compact label="Patrols completed" :value="$stats['patrols_completed']" icon="patrols" />
                        <x-stat-card compact label="Incidents" :value="$stats['incidents_reported']" icon="incidents" :tone="$stats['incidents_reported'] > 0 ? 'warning' : 'default'" />
                        <button type="button" wire:click="setTab('sites')" class="min-w-0 text-left">
                            <x-stat-card compact label="Assigned sites" :value="$stats['sites_assigned']" icon="sites" class="h-full w-full" />
                        </button>
                    </div>
                </x-section-card>

                <div class="stat-grid">
                    @foreach ($statusMetrics as $metric)
                        <div class="flex min-w-0 items-center gap-3 px-4 py-3" wire:key="status-metric-{{ $loop->index }}">
                            <div class="min-w-0 flex-1">
                                <div @class([
                                    'text-lg font-semibold tracking-tight tabular-nums',
                                    'text-emerald-700 dark:text-emerald-400' => ($metric['tone'] ?? '') === 'success',
                                    'text-amber-700 dark:text-amber-400' => ($metric['tone'] ?? '') === 'warning',
                                    'text-zinc-900 dark:text-zinc-50' => ! in_array($metric['tone'] ?? '', ['success', 'warning'], true),
                                ])>{{ $metric['value'] }}</div>
                                <div class="mt-0.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $metric['label'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="profile-overview-columns guard-overview-columns">
                    <div class="min-w-0 space-y-3">
                        <x-section-card title="General information" compact>
                            <dl class="profile-dl">
                                <div class="profile-dl-row">
                                    <dt class="profile-dl-label">Region</dt>
                                    <dd class="profile-dl-value">{{ $guard->branch?->name ?? '—' }}</dd>
                                </div>
                                <div class="profile-dl-row">
                                    <dt class="profile-dl-label">Duty</dt>
                                    <dd class="profile-dl-value font-normal">{{ $guard->dutyTypeLabel() }}</dd>
                                </div>
                                <div class="profile-dl-row">
                                    <dt class="profile-dl-label">Rank</dt>
                                    <dd class="profile-dl-value font-normal">{{ $guard->rank ?: '—' }}</dd>
                                </div>
                                <div class="profile-dl-row">
                                    <dt class="profile-dl-label">Phone</dt>
                                    <dd class="profile-dl-value font-normal">
                                        @if ($guard->phone)
                                            <a class="page-link" href="tel:{{ $guard->phone }}">{{ $guard->phone }}</a>
                                        @else
                                            —
                                        @endif
                                    </dd>
                                </div>
                                <div class="profile-dl-row">
                                    <dt class="profile-dl-label">Hire date</dt>
                                    <dd class="profile-dl-value tabular-nums font-normal">{{ $guard->hire_date?->format('M j, Y') ?? '—' }}</dd>
                                </div>
                                <div class="profile-dl-row">
                                    <dt class="profile-dl-label">Assigned sites</dt>
                                    <dd class="profile-dl-value tabular-nums font-normal">{{ $stats['sites_assigned'] }}</dd>
                                </div>
                            </dl>
                            <div class="mt-2 flex flex-wrap gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                                <x-button size="sm" variant="secondary" wire:click="setTab('profile')">Edit profile</x-button>
                                <x-button size="sm" variant="secondary" wire:click="setTab('sites')">Assign sites</x-button>
                                <x-button size="sm" variant="secondary" wire:click="setTab('files')">Upload docs</x-button>
                                <x-button size="sm" variant="secondary" wire:click="setTab('qualifications')">Qualifications</x-button>
                            </div>
                        </x-section-card>

                        <x-section-card title="Recent shifts" compact>
                            @forelse ($recentActivity['shifts'] as $assignment)
                                <div class="border-t border-zinc-100 py-2 text-sm first:border-t-0 first:pt-0 last:pb-0 dark:border-zinc-800" wire:key="recent-shift-{{ $assignment->id }}">
                                    <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $assignment->shift?->site?->name ?? 'Site' }}</div>
                                    <div class="text-xs text-zinc-500">{{ $assignment->shift?->starts_at?->format('M j, Y g:i A') }} · {{ ucfirst(str_replace('_', ' ', \App\Support\EnumHelper::value($assignment->status))) }}</div>
                                </div>
                            @empty
                                <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No recent shifts.</span> Shifts from the last 14 days appear here.</p>
                            @endforelse
                        </x-section-card>

                        <x-section-card title="Recent incidents" compact>
                            @forelse ($recentActivity['incidents'] as $incident)
                                <div class="border-t border-zinc-100 py-2 text-sm first:border-t-0 first:pt-0 last:pb-0 dark:border-zinc-800" wire:key="recent-inc-{{ $incident->id }}">
                                    <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $incident->title ?? 'Incident #'.$incident->id }}</div>
                                    <div class="text-xs text-zinc-500">{{ $incident->created_at?->format('M j, Y g:i A') }} · {{ ucfirst(str_replace('_', ' ', \App\Support\EnumHelper::value($incident->status))) }}</div>
                                </div>
                            @empty
                                <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No recent incidents.</span> Incidents linked to this guard’s shifts appear here.</p>
                            @endforelse
                        </x-section-card>
                    </div>

                    <div class="guard-overview-verification flex min-w-0 flex-col gap-3">
                        <x-section-card id="guard-verification" title="Know Your Guard" compact class="scroll-mt-20">
                            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach($checklist['items'] as $item)
                                    <li class="flex items-center justify-between gap-2 py-2 text-sm first:pt-0 last:pb-0">
                                        <div class="flex min-w-0 items-center gap-2.5">
                                            @if ($item['passed'])
                                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/15 dark:bg-emerald-950/40 dark:text-emerald-300">
                                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                </span>
                                                <span class="text-zinc-600 dark:text-zinc-300">
                                                    {{ $item['label'] }}
                                                    @if (! empty($item['optional']))
                                                        <span class="text-xs font-normal text-zinc-400">(optional)</span>
                                                    @endif
                                                </span>
                                            @else
                                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-zinc-200 text-zinc-300 dark:border-zinc-700">○</span>
                                                <span class="{{ ! empty($item['optional']) ? 'text-zinc-500 dark:text-zinc-400' : 'font-medium text-zinc-900 dark:text-zinc-100' }}">
                                                    {{ $item['label'] }}
                                                    @if (! empty($item['optional']))
                                                        <span class="text-xs font-normal text-zinc-400">(optional)</span>
                                                    @endif
                                                </span>
                                            @endif
                                        </div>
                                        @if (! $item['passed'] && ! empty($item['tab']))
                                            <button type="button" wire:click="setTab('{{ $item['tab'] }}')" class="page-link shrink-0">
                                                {{ ! empty($item['optional']) ? 'Add →' : 'Fix →' }}
                                            </button>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>

                            <div class="mt-2 flex flex-wrap gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                                @if ($guard->verification_status !== 'verified' && $guard->verification_status !== 'suspended')
                                    <x-button wire:click="submitForReview" variant="secondary" size="sm">Submit for review</x-button>
                                @endif
                                @if ($checklist['ready'] && $guard->verification_status !== 'verified' && $guard->verification_status !== 'suspended')
                                    <x-button wire:click="markVerified" size="sm">Mark verified</x-button>
                                @endif
                                @if ($guard->verification_status === 'verified')
                                    <x-button wire:click="suspend" variant="danger" size="sm" wire:confirm="Suspend verification? The QR code will stay the same and show suspended when scanned.">Suspend</x-button>
                                @endif
                                @if ($guard->verification_status === 'suspended')
                                    <x-button wire:click="reinstate" size="sm" wire:confirm="Reinstate verification? The existing QR code will keep working.">Reinstate</x-button>
                                @endif
                            </div>

                            @if (in_array($guard->verification_status, ['verified', 'suspended'], true) && $verifyUrl && $qrSvg)
                                <div class="mt-3 flex items-start gap-3 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                                    <div class="rounded-lg border border-zinc-200 bg-white p-2 dark:border-zinc-700">{!! $qrSvg !!}</div>
                                    <div class="text-xs text-zinc-500">
                                        <p class="break-all">{{ $verifyUrl }}</p>
                                        @if ($lastScannedAt)
                                            <p class="mt-1">Last scanned {{ $lastScannedAt->format('M j, Y g:i A') }}</p>
                                        @endif
                                        @if ($guard->verification_status === 'verified')
                                            <x-button wire:click="rotateQrToken" variant="secondary" size="sm" class="mt-2" wire:confirm="Rotate QR code? Printed cards will need reprinting.">Rotate QR</x-button>
                                        @elseif ($guard->verification_status === 'suspended')
                                            <p class="mt-2 font-medium text-red-600">Suspended — scans show suspended status. Reinstate to restore normal verification.</p>
                                        @endif
                                    </div>
                                </div>
                            @elseif ($guard->verification_status === 'verified')
                                <x-button wire:click="issueQrToken" size="sm" class="mt-4">Issue QR code</x-button>
                            @endif
                        </x-section-card>

                        <x-section-card id="guard-id-card" title="ID card preview" compact class="scroll-mt-20">
                            @if ($idCardEligibility['can_download'])
                                <div class="mb-3 flex justify-center">
                                    <x-segment-control field="idCardPreviewSide" :active="$idCardPreviewSide" :options="['front' => 'Front', 'back' => 'Back']" />
                                </div>
                                <div class="flex justify-center" wire:key="card-{{ $idCardPreviewSide }}-{{ $guard->id }}">
                                    <x-guard-id-card-preview :brand="$idCardBrand" :card="$idCardData" :side="$idCardPreviewSide" :photo-url="$photoUrl" :logo-url="$idCardBrand['logo_url']" :qr-svg="$qrSvg" />
                                </div>
                                <div class="mt-4 flex flex-wrap justify-center gap-2">
                                    <x-button :href="route('guards.id-card.print', $guard)" target="_blank" rel="noopener" class="justify-center" size="sm">Print ID card</x-button>
                                    <x-button :href="route('guards.id-card', ['guard' => $guard, 'format' => 'pdf'])" variant="secondary" class="justify-center" size="sm">Download PDF</x-button>
                                    <x-button :href="route('guards.id-card', ['guard' => $guard, 'format' => 'png'])" variant="secondary" class="justify-center" size="sm">Download PNG</x-button>
                                </div>
                            @else
                                <x-empty-state compact title="ID card unavailable" :description="$idCardEligibility['message']">
                                    <x-slot:actions><x-button size="sm" variant="secondary" href="#guard-verification">Review verification</x-button></x-slot:actions>
                                </x-empty-state>
                            @endif
                        </x-section-card>
                    </div>
                </div>
            </div>
        @endif

        @if ($activeTab === 'profile')
            <div class="space-y-4">
                <div class="grid items-start gap-4 lg:grid-cols-3">
                    <x-section-card class="!h-auto" title="Photo" description="Used on ID cards and KYG verification.">
                        @if ($guard->photo_path)
                            <img src="{{ route('files.guard-photo', $guard) }}" alt="" class="mx-auto h-36 w-28 rounded-xl border border-zinc-200 object-cover shadow-sm dark:border-zinc-700">
                        @else
                            <div class="mx-auto flex h-36 w-28 items-center justify-center rounded-xl border border-zinc-200 bg-zinc-100 text-2xl font-semibold text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400">
                                {{ strtoupper(substr($guard->first_name, 0, 1).substr($guard->last_name, 0, 1)) }}
                            </div>
                        @endif
                        <form wire:submit="uploadPhoto" class="mt-3 space-y-2">
                            <input aria-label="Guard photo" wire:model.live="photoFile" type="file" accept="image/*" class="form-input text-xs">
                            @error('photoFile') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <x-button type="submit" size="sm">Upload photo</x-button>
                        </form>
                    </x-section-card>

                    <div class="lg:col-span-2">
                        <x-form-card title="Personal details" description="Contact info, employment status, and linked login.">
                            <form wire:submit="saveProfile" class="grid gap-3 sm:grid-cols-2">
                                <x-input wire:model.live="profileForm.employee_number" label="Employee #" />
                                <x-select wire:model.live="profileForm.status" label="Status">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </x-select>
                                <x-input wire:model.live="profileForm.first_name" label="First name" />
                                <x-input wire:model.live="profileForm.last_name" label="Last name" />
                                <x-input wire:model.live="profileForm.phone" label="Phone" />
                                <x-input wire:model.live="profileForm.email" label="Email" type="email" />
                                <x-input wire:model.live="profileForm.monthly_rate" label="Monthly rate" type="number" step="0.01" />
                                <x-input wire:model.live="profileForm.hire_date" label="Hire date" type="date" />
                                <x-select wire:model.live="profileForm.user_id" label="Linked user account" class="sm:col-span-2">
                                    <option value="">None</option>
                                    @foreach($users as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                                    @endforeach
                                </x-select>
                                <x-input wire:model.live="profileForm.emergency_contact_name" label="Emergency contact" />
                                <x-input wire:model.live="profileForm.emergency_contact_phone" label="Emergency phone" />
                                <div class="sm:col-span-2">
                                    <x-button type="submit">Save profile</x-button>
                                </div>
                            </form>
                        </x-form-card>
                    </div>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <x-form-card title="Department" description="Region, duty type, and rank.">
                        <form wire:submit="saveDepartment" class="space-y-3">
                            <div>
                                <x-select wire:model.live="departmentForm.branch_id" label="Region">
                                    <option value="">None</option>
                                    @foreach($branches as $branch)
                                        <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                    @endforeach
                                </x-select>
                                <a href="{{ route('dispatch.deployments', ['tab' => 'regions']) }}" class="page-link mt-1 inline-block text-xs">Manage regions</a>
                            </div>
                            <x-select wire:model.live="departmentForm.duty_type" label="Duty type">
                                @foreach($dutyTypes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </x-select>
                            <x-input wire:model.live="departmentForm.rank" label="Rank / title" />
                            <x-button type="submit" size="sm">Save department</x-button>
                        </form>
                    </x-form-card>

                    <x-form-card title="Preferences" description="Assignment visibility and notifications.">
                        <form wire:submit="saveSettings" class="space-y-4">
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                <input type="checkbox" wire:model.live="settingsForm.show_current_assignment" class="rounded border-zinc-300 dark:border-zinc-600">
                                Show current assignment on public KYG page
                            </label>
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                <input type="checkbox" wire:model.live="settingsForm.notify_on_shift_change" class="rounded border-zinc-300 dark:border-zinc-600">
                                Notify on shift changes
                            </label>
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                <input type="checkbox" wire:model.live="settingsForm.allow_open_shift_bids" class="rounded border-zinc-300 dark:border-zinc-600">
                                Allow open shift bids
                            </label>
                            <x-select wire:model.live="settingsForm.preferred_contact_method" label="Preferred contact method">
                                <option value="phone">Phone</option>
                                <option value="email">Email</option>
                                <option value="sms">SMS</option>
                            </x-select>
                            <x-button type="submit" size="sm">Save preferences</x-button>
                        </form>
                    </x-form-card>
                </div>
            </div>
        @endif

        @if ($activeTab === 'profile' && ($patrolReaders->isNotEmpty() || $readerMappings->isNotEmpty()))
            <x-section-card title="Patrol reader IDs" compact>
                @if ($readerMappings->isNotEmpty())
                    <ul class="mb-3 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                        @foreach ($readerMappings as $mapping)
                            <li class="flex flex-wrap justify-between gap-2 py-2">
                                <span>{{ $mapping->name }}</span>
                                <div class="flex items-center gap-3">
                                    <span class="font-mono">{{ $mapping->external_id }}</span>
                                    @can('update', $guard)
                                        <button type="button" class="table-action-danger" wire:click="removeReaderMapping({{ $mapping->id }})"
                                            wire:confirm="Remove this patrol reader ID mapping?" aria-label="Remove Guard ID {{ $mapping->external_id }}">Remove</button>
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @can('update', $guard)
                    @if ($patrolReaders->isNotEmpty())
                        <form wire:submit="saveReaderMapping" class="grid items-end gap-3 sm:grid-cols-3">
                            <x-select wire:model="readerForm.reader_id" label="Patrol reader">
                                <option value="">Select reader</option>
                                @foreach ($patrolReaders as $reader)
                                    <option value="{{ $reader->id }}">{{ $reader->name }} · {{ $reader->reader_number }}</option>
                                @endforeach
                            </x-select>
                            <x-input wire:model="readerForm.tag" label="Guard ID from reader" maxlength="100" />
                            <div><x-button size="sm" type="submit">Save mapping</x-button></div>
                        </form>
                    @endif
                @endcan
            </x-section-card>
        @endif

        @if ($activeTab === 'availability')
            <div class="page-split">
                <x-section-card class="!h-auto" title="Weekly availability" description="Available windows set working hours. Unavailable windows block scheduling.">
                    <x-data-table>
                        <x-table.head>
                            <tr>
                                <x-table.th>Day</x-table.th>
                                <x-table.th>Hours</x-table.th>
                                <x-table.th>Available</x-table.th>
                                <x-table.th align="right" class="w-24"></x-table.th>
                            </tr>
                        </x-table.head>
                        <tbody>
                            @forelse ($guard->availabilities as $slot)
                                <tr class="table-row-hover" wire:key="avail-{{ $slot->id }}">
                                    <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $weekdays[$slot->weekday] ?? $slot->weekday }}</x-table.td>
                                    <x-table.td muted class="whitespace-nowrap tabular-nums">{{ substr($slot->starts_at, 0, 5) }} – {{ substr($slot->ends_at, 0, 5) }}{{ $slot->ends_at < $slot->starts_at ? ' (next day)' : '' }}</x-table.td>
                                    <x-table.td><span class="status-chip {{ $slot->is_available ? 'status-chip-info' : 'status-chip-neutral' }}">{{ $slot->is_available ? 'Available' : 'Unavailable' }}</span></x-table.td>
                                    <x-table.td align="right">
                                        <div class="table-inline-actions justify-end">
                                            <button type="button" wire:click="editAvailability({{ $slot->id }})" class="table-action">Edit</button>
                                            <button type="button" wire:click="deleteAvailability({{ $slot->id }})" wire:confirm="Remove?" class="table-action text-red-600">Remove</button>
                                        </div>
                                    </x-table.td>
                                </tr>
                            @empty
                                <x-table.empty colspan="4">
                                    <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No availability set.</span> Weekly hours do not restrict scheduling for this guard.</p>
                                </x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>

                <x-form-card :title="$editingAvailabilityId ? 'Edit slot' : 'Add availability'" description="Set day, time range, and availability status.">
                    <form wire:submit="saveAvailability" class="space-y-3">
                        <x-select wire:model.live="availabilityForm.weekday" label="Day">
                            @foreach ($weekdays as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-select>
                        <x-input wire:model.live="availabilityForm.starts_at" label="Start" type="time" />
                        <x-input wire:model.live="availabilityForm.ends_at" label="End" type="time" />
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">An end time earlier than the start means the window ends the next day.</p>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" wire:model.live="availabilityForm.is_available" class="rounded border-zinc-300 dark:border-zinc-600">
                            Available
                        </label>
                        <x-button type="submit" size="sm">{{ $editingAvailabilityId ? 'Update' : 'Add' }} slot</x-button>
                    </form>
                </x-form-card>
            </div>
        @endif

        @if ($activeTab === 'files')
            <div class="profile-form-split">
                <x-section-card class="!h-auto" title="Documents on file" description="ID, clearance, and license documents for KYG." flush>
                    @forelse($guard->documents as $doc)
                        <div class="list-row-start" wire:key="doc-{{ $doc->id }}">
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $doc->typeLabel() }}</div>
                                <div class="text-xs tabular-nums text-zinc-500 dark:text-zinc-400">{{ $doc->expires_at ? 'Expires '.$doc->expires_at->format('M j, Y') : 'Expiry not recorded' }}</div>
                            </div>
                            <div class="table-inline-actions shrink-0">
                                <button type="button" wire:click="openDocumentPreview({{ $doc->id }})" class="table-action">View</button>
                                <button type="button" wire:click="deleteDocument({{ $doc->id }})" wire:confirm="Delete this document?" class="table-action text-red-600">Delete</button>
                            </div>
                        </div>
                    @empty
                        <div class="p-3">
                            <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No documents.</span> Upload ID, police clearance, and license documents.</p>
                        </div>
                    @endforelse
                </x-section-card>

                <x-form-card title="Upload document" description="Include police clearance and ID for KYG vetting.">
                    <form wire:submit="uploadDocument" class="space-y-3">
                        <x-select wire:model.live="documentForm.type" label="Type">
                            @foreach ($documentTypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-select>
                        <x-input wire:model.live="documentForm.expires_at" label="Expires" type="date" />
                        <input aria-label="Document file" wire:model.live="documentFile" type="file" class="form-input text-sm" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx">
                        @error('documentFile') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                        <x-button type="submit">Upload</x-button>
                    </form>
                </x-form-card>
            </div>
        @endif

        @if ($activeTab === 'sites')
            <div class="page-split">
                <x-section-card class="!h-auto" title="Assigned sites" description="Direct site assignments and sites from current or upcoming shifts.">
                    <x-data-table>
                        <x-table.head>
                            <tr>
                                <x-table.th>Site</x-table.th>
                                <x-table.th responsive="md">Client</x-table.th>
                                <x-table.th>Primary</x-table.th>
                                <x-table.th align="right" class="w-20"></x-table.th>
                            </tr>
                        </x-table.head>
                        <tbody>
                            @forelse ($assignedSites as $site)
                                @php $assignment = $directSiteAssignments->get($site->id); @endphp
                                <tr class="table-row-hover" wire:key="site-assign-{{ $site->id }}">
                                    <x-table.td>
                                        <a href="{{ route('sites.show', $site) }}" class="font-medium text-zinc-900 transition hover:text-accent-700 dark:text-zinc-100 dark:hover:text-accent-300">{{ $site->name }}</a>
                                    </x-table.td>
                                    <x-table.td responsive="md" muted>{{ $site->clientAccount?->name ?? '—' }}</x-table.td>
                                    <x-table.td>{{ $assignment?->is_primary ? 'Yes' : '—' }}</x-table.td>
                                    <x-table.td align="right">
                                        @if ($assignment)
                                            <div class="table-inline-actions justify-end">
                                                @if ($site->clientAccount?->email)
                                                    <button type="button" wire:click="notifyPosting({{ $assignment->id }}, 'email')" wire:confirm="Send the posting details to the client account email?" wire:loading.attr="disabled" class="table-action">Email client</button>
                                                @endif
                                                @if (\App\Services\ClientCommunicationService::whatsappEnabled($assignment->tenant_id) && $site->clientAccount?->phone)
                                                    <button type="button" wire:click="notifyPosting({{ $assignment->id }}, 'whatsapp')" wire:confirm="Send the posting details to the client account phone number via WhatsApp?" wire:loading.attr="disabled" class="table-action">WhatsApp client</button>
                                                @endif
                                                <button type="button" wire:click="removeSiteAssignment({{ $assignment->id }})" wire:confirm="Remove?" class="table-action text-red-600">Remove</button>
                                            </div>
                                        @else
                                            <span class="text-sm text-zinc-500 dark:text-zinc-400">Scheduled shift</span>
                                        @endif
                                    </x-table.td>
                                </tr>
                            @empty
                                <x-table.empty colspan="4">
                                    <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No sites assigned.</span> Assign this guard to post sites.</p>
                                </x-table.empty>
                            @endforelse
                        </tbody>
                    </x-data-table>
                </x-section-card>

                <x-form-card title="Assign site" description="Link this guard to a post site.">
                    <form wire:submit="assignSite" class="space-y-3">
                        <x-select wire:model.live="siteAssignForm.site_id" label="Site">
                            <option value="">Select site…</option>
                            @foreach ($sites as $site)
                                <option value="{{ $site->id }}">{{ $site->name }}</option>
                            @endforeach
                        </x-select>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" wire:model.live="siteAssignForm.is_primary" class="rounded border-zinc-300 dark:border-zinc-600"> Primary site
                        </label>
                        <x-input wire:model.live="siteAssignForm.notes" label="Notes" />
                        <x-button type="submit" size="sm">Assign site</x-button>
                    </form>
                </x-form-card>
            </div>
        @endif

        @if ($activeTab === 'qualifications')
            <div class="profile-stack space-y-4">
                <x-form-card title="Primary security license" description="The guard’s primary license record. Additional credentials are listed separately below.">
                    <form wire:submit="saveLicense" class="grid max-w-2xl gap-3 sm:grid-cols-2">
                        <x-input wire:model.live="licenseForm.license_number" label="License number" />
                        <x-input wire:model.live="licenseForm.license_expires_at" label="Expires" type="date" />
                        <div class="sm:col-span-2">
                            <x-button type="submit" size="sm">Save license</x-button>
                        </div>
                    </form>
                </x-form-card>

                <x-section-card title="Certifications" description="Security and professional certifications." flush>
                    <x-slot:actions><x-button size="sm" variant="secondary" wire:click="openQualificationDrawer('certification')">Add certification</x-button></x-slot:actions>
                    @forelse($guard->certifications as $cert)
                        @php
                            $certExpired = $cert->expires_at?->isBefore(today()) ?? false;
                            $certExpiringSoon = $cert->expires_at && ! $certExpired && $cert->expires_at->lte(today()->addDays(30));
                        @endphp
                        <div class="list-row-start" wire:key="cert-{{ $cert->id }}">
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $cert->name }}</div>
                                <div class="text-xs tabular-nums text-zinc-500 dark:text-zinc-400">{{ $cert->expires_at ? 'Expires '.$cert->expires_at->format('M j, Y') : 'Expiry not recorded' }}</div>
                            </div>
                            <span @class(['status-chip', 'status-chip-warning' => $certExpired || $certExpiringSoon, 'status-chip-info' => $cert->expires_at && ! $certExpired && ! $certExpiringSoon, 'status-chip-neutral' => ! $cert->expires_at])>
                                {{ $certExpired ? 'Expired' : ($certExpiringSoon ? 'Expires soon' : ($cert->expires_at ? 'Current' : 'No expiry date')) }}
                            </span>
                            <div class="table-inline-actions shrink-0">
                                <button type="button" wire:click="deleteCertification({{ $cert->id }})" wire:confirm="Remove?" class="table-action text-red-600">Remove</button>
                            </div>
                        </div>
                    @empty
                        <div class="p-3">
                            <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No certifications.</span> Add security certifications for this guard.</p>
                        </div>
                    @endforelse
                </x-section-card>

                <x-section-card title="Skills" description="Competencies used for deployment matching.">
                    <x-slot:actions><x-button size="sm" variant="secondary" wire:click="openQualificationDrawer('skill')">Add skill</x-button></x-slot:actions>
                    @if ($guard->skills->isEmpty())
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">No skills recorded. Add competencies used for deployment matching.</p>
                    @else
                        <x-data-table>
                            <x-table.head>
                                <tr>
                                    <x-table.th>Skill</x-table.th>
                                    <x-table.th>Level</x-table.th>
                                    <x-table.th align="right" class="w-20"></x-table.th>
                                </tr>
                            </x-table.head>
                            <tbody>
                                @foreach($guard->skills as $skill)
                                    <tr class="table-row-hover" wire:key="skill-{{ $skill->id }}">
                                        <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $skill->skill }}</x-table.td>
                                        <x-table.td muted>{{ $skillLevels[$skill->level] ?? $skill->level }}</x-table.td>
                                        <x-table.td align="right">
                                            <div class="table-inline-actions justify-end">
                                                <button type="button" wire:click="deleteSkill({{ $skill->id }})" wire:confirm="Remove?" class="table-action text-red-600">Remove</button>
                                            </div>
                                        </x-table.td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </x-data-table>
                    @endif
                </x-section-card>

                <x-section-card title="Training history" description="Completed courses and renewals." flush>
                    <x-slot:actions><x-button size="sm" variant="secondary" wire:click="openQualificationDrawer('training')">Add training</x-button></x-slot:actions>
                    @forelse($guard->trainingRecords as $row)
                        <div class="list-row-start" wire:key="training-{{ $row->id }}">
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $row->course_name }}</div>
                                <div class="text-xs tabular-nums text-zinc-500 dark:text-zinc-400">{{ $row->completed_on ? 'Completed '.$row->completed_on->format('M j, Y') : 'Completion date not recorded' }}@if ($row->expires_on) · Expires {{ $row->expires_on->format('M j, Y') }}@endif</div>
                            </div>
                            <div class="table-inline-actions shrink-0">
                                <button type="button" wire:click="editTraining({{ $row->id }})" class="table-action">Edit</button>
                                <button type="button" wire:click="deleteTraining({{ $row->id }})" wire:confirm="Delete this training record?" class="table-action text-red-600">Delete</button>
                            </div>
                        </div>
                    @empty
                        <div class="p-3">
                            <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No training records.</span> Log completed courses and renewals.</p>
                        </div>
                    @endforelse
                </x-section-card>
            </div>
            @if ($qualificationDrawer === 'certification')
                <x-drawer title="Add certification" close-method="closeQualificationDrawer">
                    <x-drawer-form wire:submit="saveCertification" submit-label="Add certification" target="saveCertification" close-method="closeQualificationDrawer">
                        <x-input wire:model.live="certForm.name" label="Name" />
                        <x-input wire:model.live="certForm.issuer" label="Issuer" />
                        <x-input wire:model.live="certForm.issued_at" label="Issued" type="date" />
                        <x-input wire:model.live="certForm.expires_at" label="Expires" type="date" />
                    </x-drawer-form>
                </x-drawer>
            @endif
            @if ($qualificationDrawer === 'skill')
                <x-drawer title="Add skill" close-method="closeQualificationDrawer">
                    <x-drawer-form wire:submit="saveSkill" submit-label="Add skill" target="saveSkill" close-method="closeQualificationDrawer">
                        <x-select wire:model.live="skillForm.skill" label="Skill">
                            <option value="">Select…</option>
                            @foreach ($skillOptions as $skill)
                                <option value="{{ $skill }}">{{ $skill }}</option>
                            @endforeach
                            <option value="_other">Other</option>
                        </x-select>
                        @if ($skillForm['skill'] === '_other')
                            <x-input wire:model.live="skillForm.skill_custom" label="Custom skill" />
                        @endif
                        <x-select wire:model.live="skillForm.level" label="Level">
                            @foreach ($skillLevels as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-select>
                    </x-drawer-form>
                </x-drawer>
            @endif
            @if ($qualificationDrawer === 'training')
                <x-drawer :title="$editingTrainingId ? 'Edit training record' : 'Add training record'" close-method="closeQualificationDrawer">
                    <x-drawer-form wire:submit="saveTraining" :submit-label="$editingTrainingId ? 'Update training' : 'Save training'" target="saveTraining" close-method="closeQualificationDrawer">
                        <x-select wire:model.live="trainingForm.course_name" label="Course">
                            <option value="">Select…</option>
                            @foreach ($trainingCourses as $course)
                                <option value="{{ $course }}">{{ $course }}</option>
                            @endforeach
                            <option value="_other">Other</option>
                        </x-select>
                        @if ($trainingForm['course_name'] === '_other')
                            <x-input wire:model.live="trainingForm.course_custom" label="Custom course" />
                        @endif
                        <x-input wire:model.live="trainingForm.provider" label="Provider" />
                        <x-input wire:model.live="trainingForm.completed_on" label="Completed" type="date" />
                        <x-input wire:model.live="trainingForm.expires_on" label="Expires" type="date" />
                    </x-drawer-form>
                </x-drawer>
            @endif
        @endif

        @if ($activeTab === 'hr')
            <div class="space-y-4">
                <div class="page-split">
                    <x-section-card class="!h-auto" title="Notes" description="Internal history for this guard" flush>
                        @forelse ($guard->notes as $note)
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
                                    <button type="button" wire:click="deleteNote({{ $note->id }})" wire:confirm="Delete?" class="table-action text-red-600">Delete</button>
                                </div>
                            </div>
                        @empty
                            <div class="p-3">
                                <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No notes.</span> Add internal notes about this guard.</p>
                            </div>
                        @endforelse
                    </x-section-card>

                    <x-form-card collapsible :open="false" title="Add note" description="Visible to staff with access to this profile.">
                        <form wire:submit="addNote" class="space-y-3">
                            <div>
                                <label for="guard-note-body" class="form-label">Note</label>
                                <textarea id="guard-note-body" wire:model.live="noteForm.body" rows="5" class="form-input mt-1"></textarea>
                            </div>
                            @error('noteForm.body') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                <input type="checkbox" wire:model.live="noteForm.is_internal" class="rounded border-zinc-300 dark:border-zinc-600"> Internal only
                            </label>
                            <x-button type="submit" size="sm">Add note</x-button>
                        </form>
                    </x-form-card>
                </div>

                <div class="page-split">
                    <x-section-card class="!h-auto" title="Reminders" description="Follow-ups for license renewals, training, etc.">
                        <x-data-table>
                            <x-table.head>
                                <tr>
                                    <x-table.th>Title</x-table.th>
                                    <x-table.th responsive="md">Due</x-table.th>
                                    <x-table.th>Status</x-table.th>
                                    <x-table.th align="right" class="w-28"></x-table.th>
                                </tr>
                            </x-table.head>
                            <tbody>
                                @forelse ($guard->reminders as $reminder)
                                    <tr class="table-row-hover" wire:key="reminder-{{ $reminder->id }}">
                                        <x-table.td class="font-medium text-zinc-900 dark:text-zinc-100">{{ $reminder->title }}</x-table.td>
                                        <x-table.td responsive="md" muted class="tabular-nums">{{ $reminder->due_at->format('M j, Y g:i A') }}</x-table.td>
                                        <x-table.td><span class="status-chip {{ $reminder->is_completed ? 'status-chip-info' : 'status-chip-warning' }}">{{ $reminder->is_completed ? 'Completed' : 'Pending' }}</span></x-table.td>
                                        <x-table.td align="right">
                                            <div class="table-inline-actions justify-end">
                                                @unless ($reminder->is_completed)
                                                    <button type="button" wire:click="completeReminder({{ $reminder->id }})" class="table-action text-emerald-700">Done</button>
                                                @endunless
                                                <button type="button" wire:click="deleteReminder({{ $reminder->id }})" wire:confirm="Delete?" class="table-action text-red-600">Delete</button>
                                            </div>
                                        </x-table.td>
                                    </tr>
                                @empty
                                    <x-table.empty colspan="4">
                                        <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No reminders.</span> Set follow-ups for license renewals, training, etc.</p>
                                    </x-table.empty>
                                @endforelse
                            </tbody>
                        </x-data-table>
                    </x-section-card>

                    <x-form-card collapsible :open="false" title="Add reminder" description="Set a due date for follow-up tasks.">
                        <form wire:submit="addReminder" class="space-y-3">
                            <x-input wire:model.live="reminderForm.title" label="Title" />
                            <x-input wire:model.live="reminderForm.due_at" label="Due date" type="datetime-local" />
                            @error('reminderForm.due_at') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <x-button type="submit" size="sm">Add reminder</x-button>
                        </form>
                    </x-form-card>
                </div>

                <div class="page-split">
                    <x-section-card class="!h-auto" title="Disciplinary records" description="Warnings and actions recorded for this guard.">
                        <x-data-table>
                            <x-table.head>
                                <tr>
                                    <x-table.th>Date</x-table.th>
                                    <x-table.th>Type</x-table.th>
                                    <x-table.th responsive="md">Description</x-table.th>
                                    <x-table.th responsive="lg">Action</x-table.th>
                                    <x-table.th align="right" class="w-20"></x-table.th>
                                </tr>
                            </x-table.head>
                            <tbody>
                                @forelse ($guard->disciplinaryRecords as $record)
                                    <tr class="table-row-hover" wire:key="disc-{{ $record->id }}">
                                        <x-table.td muted class="tabular-nums">{{ $record->occurred_on?->format('M j, Y') }}</x-table.td>
                                        <x-table.td><x-badge :status="$record->type" /></x-table.td>
                                        <x-table.td responsive="md" class="text-zinc-700 dark:text-zinc-300">{{ $record->description }}</x-table.td>
                                        <x-table.td responsive="lg" muted>{{ $record->action_taken }}</x-table.td>
                                        <x-table.td align="right">
                                            <div class="table-inline-actions justify-end">
                                                <button type="button" wire:click="deleteDisciplinary({{ $record->id }})" wire:confirm="Delete this record?" class="table-action text-red-600">Delete</button>
                                            </div>
                                        </x-table.td>
                                    </tr>
                                @empty
                                    <x-table.empty colspan="5">
                                        <p class="text-sm text-zinc-500 dark:text-zinc-400"><span class="font-medium">No disciplinary records.</span> Warnings and actions are recorded here.</p>
                                    </x-table.empty>
                                @endforelse
                            </tbody>
                        </x-data-table>
                    </x-section-card>

                    <x-form-card collapsible :open="false" title="Add record" description="Log warnings, reprimands, and other actions.">
                        <form wire:submit="saveDisciplinary" class="space-y-3">
                            <x-input wire:model.live="disciplinaryForm.occurred_on" label="Date" type="date" />
                            <x-select wire:model.live="disciplinaryForm.type" label="Type">
                                <option value="warning">Warning</option>
                                <option value="reprimand">Reprimand</option>
                                <option value="suspension">Suspension</option>
                                <option value="termination">Termination</option>
                            </x-select>
                            <x-textarea wire:model.live="disciplinaryForm.description" label="Description" rows="3" />
                            <x-textarea wire:model.live="disciplinaryForm.action_taken" label="Action taken" rows="2" />
                            <x-button type="submit" size="sm">Add record</x-button>
                        </form>
                    </x-form-card>
                </div>
            </div>
        @endif

        </x-profile-layout>
    </x-page-shell>

    @if ($previewDocument)
        <x-modal
            :title="$previewDocument->typeLabel()"
            :description="$previewDocument->expires_at ? 'Expires '.$previewDocument->expires_at->format('M j, Y') : 'No expiry'"
            :width="$previewDocument->isPdfPreview() ? 'xl' : 'lg'"
            closeMethod="closeDocumentPreview"
        >
            @if ($previewDocument->isImagePreview())
                <div class="flex items-center justify-center bg-zinc-100 p-4">
                    <img src="{{ route('files.guard-document', $previewDocument) }}" alt="" class="max-h-[70vh] max-w-full object-contain">
                </div>
            @elseif ($previewDocument->isPdfPreview())
                <iframe src="{{ route('files.guard-document', $previewDocument) }}" class="h-[75vh] w-full border-0"></iframe>
            @else
                <div class="px-5 py-8 text-center">
                    <p class="text-sm text-zinc-600">Preview not available for this file type.</p>
                    <x-button variant="secondary" :href="route('files.guard-document', $previewDocument)" target="_blank" class="mt-4">Download</x-button>
                </div>
            @endif
        </x-modal>
    @endif
</div>
