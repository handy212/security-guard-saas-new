<div>
    <x-flash-status type="success" />

    <x-section-card title="Tour plans" flush>
        <x-slot:actions>
            @can('update', $site)
                <x-button size="sm" wire:click="openPlan">+ Tour plan</x-button>
            @endcan
        </x-slot:actions>

        <x-data-table>
            <x-table.head>
                <tr>
                    <x-table.th>Plan name</x-table.th>
                    <x-table.th>Begin date</x-table.th>
                    <x-table.th>End date</x-table.th>
                    <x-table.th responsive="md">Checkpoints</x-table.th>
                    <x-table.th responsive="md">Schedules</x-table.th>
                    <x-table.th align="right">Actions</x-table.th>
                </tr>
            </x-table.head>
            @forelse ($plans as $plan)
                <tbody wire:key="tour-plan-{{ $plan->id }}" x-data="{ expanded: false }">
                    <tr class="table-row-hover">
                        <x-table.td class="font-medium">
                            <button type="button" class="table-action"
                                aria-expanded="false" :aria-expanded="expanded"
                                aria-controls="tour-plan-schedule-{{ $plan->id }}" @click="expanded = !expanded">
                                <span aria-hidden="true" x-text="expanded ? '−' : '+'">+</span>
                                {{ $plan->name }}
                            </button>
                        </x-table.td>
                        <x-table.td>{{ $plan->begin_on->toDateString() }}</x-table.td>
                        <x-table.td>{{ $plan->end_on->toDateString() }}</x-table.td>
                        <x-table.td responsive="md">{{ $plan->checkpoints_count }}</x-table.td>
                        <x-table.td responsive="md">{{ count($plan->schedules) }}</x-table.td>
                        <x-table.td align="right">
                            <div class="table-inline-actions justify-end">
                                <a class="table-action" href="{{ route('sites.tour-plans.output', [$site, $plan, 'print']) }}" target="_blank" rel="noopener">Print</a>
                                <a class="table-action" href="{{ route('sites.tour-plans.output', [$site, $plan, 'csv']) }}">Export CSV</a>
                                @can('update', $site)
                                    <button type="button" wire:click="openPlan({{ $plan->id }})" class="table-action">Edit</button>
                                    <button type="button" wire:click="deletePlan({{ $plan->id }})"
                                        wire:confirm="Delete this tour plan?" class="table-action-danger">Delete</button>
                                @endcan
                            </div>
                        </x-table.td>
                    </tr>
                    <tr id="tour-plan-schedule-{{ $plan->id }}" x-show="expanded" x-cloak>
                        <x-table.td colspan="6">
                            @include('livewire.sites.tour-plan-schedule-table', [
                                'planName' => $plan->name,
                                'rows' => $plan->scheduleRows($guards),
                            ])
                        </x-table.td>
                    </tr>
                </tbody>
            @empty
                <tbody>
                    <x-table.empty colspan="6">
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">No tour plans yet.</p>
                    </x-table.empty>
                </tbody>
            @endforelse
        </x-data-table>
    </x-section-card>

    @if ($step)
        <div wire:key="tour-plan-dialog" x-data x-trap.inert.noscroll="true" @keydown.escape.stop="$wire.closePlan()">
            <x-modal title="Plan Setup" width="xl" close-method="closePlan">
                <ol aria-label="Plan setup steps" class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (['Basic Settings', 'Checkpoint Setup', 'Schedule Setup', 'Restday Setup'] as $label)
                        <li @if ($step === $loop->iteration) aria-current="step" @endif
                            @class(['flex items-center gap-2 text-sm', 'font-semibold' => $step === $loop->iteration, 'text-zinc-500 dark:text-zinc-400' => $step < $loop->iteration])>
                            <span aria-hidden="true" @class([
                                'grid size-8 shrink-0 place-items-center rounded-full border',
                                'border-blue-600 bg-blue-600 text-white' => $step === $loop->iteration,
                                'border-blue-500 text-blue-600 dark:text-blue-400' => $step > $loop->iteration,
                                'border-zinc-300 dark:border-zinc-700' => $step < $loop->iteration,
                            ])>{{ $step > $loop->iteration ? '✓' : $loop->iteration }}</span>
                            <span>{{ $label }}</span>
                            @unless ($loop->last)
                                <span aria-hidden="true" @class([
                                    'hidden flex-1 border-t sm:block',
                                    'border-blue-600' => $step > $loop->iteration,
                                    'border-zinc-200 dark:border-zinc-800' => $step <= $loop->iteration,
                                ])></span>
                            @endunless
                        </li>
                    @endforeach
                </ol>

                <form wire:submit="{{ $batchForm ? 'generateBatchSchedule' : ($step === 4 ? 'savePlan' : 'nextStep') }}">
                    <div wire:key="tour-plan-step-{{ $step }}">
                        @if ($step === 1)
                            <div class="card-surface mx-auto max-w-md space-y-5 p-5 sm:p-6">
                                <x-input wire:model="planForm.name" label="Plan Name" maxlength="50" required />
                                <x-input wire:model="planForm.begin_on" label="Begin Date" type="date" required />
                                <x-input wire:model="planForm.end_on" label="End Date" type="date" required />
                            </div>
                        @elseif ($step === 2)
                            <div class="grid gap-4 md:grid-cols-2" x-data="{ selected: $wire.entangle('planForm.checkpoint_ids') }">
                                @foreach ([false, true] as $selectedPanel)
                                    <section class="card-surface space-y-3 p-4" x-data="{ search: '' }">
                                        <h3 class="text-sm font-semibold">{{ $selectedPanel ? 'Selected Checkpoints' : 'Available Checkpoints' }}</h3>
                                        <label class="sr-only" for="plan-checkpoint-search-{{ (int) $selectedPanel }}">Search {{ $selectedPanel ? 'selected' : 'available' }} checkpoints</label>
                                        <input type="search" id="plan-checkpoint-search-{{ (int) $selectedPanel }}" x-model="search" class="form-input" placeholder="Search checkpoints">
                                        <ul class="min-h-32 max-h-60 space-y-1 overflow-y-auto">
                                            @foreach ($checkpoints as $checkpoint)
                                                <li wire:key="plan-checkpoint-{{ (int) $selectedPanel }}-{{ $checkpoint->id }}"
                                                    x-show="selected.includes('{{ $checkpoint->id }}') === @js($selectedPanel) && @js(strtolower($checkpoint->name)).includes(search.trim().toLowerCase())">
                                                    <div class="flex items-center justify-between gap-2 rounded-md px-2 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                                        <span class="break-words text-sm">{{ $checkpoint->name }}</span>
                                                        @if ($selectedPanel)
                                                            <button type="button" class="table-action" aria-label="Remove {{ $checkpoint->name }}" @click="selected = selected.filter(id => id !== '{{ $checkpoint->id }}')">Remove</button>
                                                        @else
                                                            <button type="button" class="table-action" aria-label="Add {{ $checkpoint->name }}" @click="selected = [...selected, '{{ $checkpoint->id }}']">Add</button>
                                                        @endif
                                                    </div>
                                                </li>
                                            @endforeach
                                            @if ($checkpoints->isEmpty() && !$selectedPanel)
                                                <li class="text-sm text-zinc-500">No checkpoints for this site.</li>
                                            @endif
                                            @if ($selectedPanel)
                                                <li x-show="selected.length === 0" class="text-sm text-zinc-500">No checkpoints selected.</li>
                                            @endif
                                        </ul>
                                    </section>
                                @endforeach
                            </div>
                            @foreach ($errors->get('planForm.checkpoint_ids*') as $messages)
                                <p class="mt-2 text-sm text-red-600" role="alert">{{ $messages[0] }}</p>
                            @endforeach
                        @elseif ($step === 3)
                            <div class="space-y-4">
                                <div class="flex flex-wrap gap-2">
                                    <x-button size="sm" variant="secondary" wire:click="openBatchSchedule" :disabled="(bool) $batchForm">Batch Schedule</x-button>
                                    <x-button size="sm" wire:click="addSchedule">+ Add Schedule</x-button>
                                </div>

                                @if ($batchForm)
                                    <section class="card-surface space-y-4 p-4">
                                        <h3 class="text-sm font-semibold">Batch Schedule</h3>
                                        <fieldset>
                                            <legend class="form-label">Patrol days</legend>
                                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                                                @foreach ($days as $day => $name)
                                                    <label class="flex items-center gap-2 text-sm">
                                                        <input type="checkbox" wire:model="batchForm.days" value="{{ $day }}">
                                                        {{ $name }}
                                                    </label>
                                                @endforeach
                                            </div>
                                            @error('batchForm.days')
                                                <p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>
                                            @enderror
                                        </fieldset>
                                        <x-select wire:model="batchForm.guard_id" label="Guard Name">
                                            <option value="">Unassigned</option>
                                            @foreach ($guards as $guard)
                                                <option value="{{ $guard->id }}">{{ $guard->full_name }}</option>
                                            @endforeach
                                        </x-select>
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <x-input wire:model="batchForm.begin_time" label="First Patrol Starts" type="time" />
                                            <div class="space-y-2">
                                                <x-input wire:model="batchForm.end_time" label="Last Patrol Ends By" type="time" />
                                                <label class="flex items-center gap-2 text-sm">
                                                    <input type="checkbox" wire:model="batchForm.end_next_day"> The next day
                                                </label>
                                            </div>
                                            <x-input wire:model="batchForm.patrol_minutes" label="Patrol Time (minutes)" type="number" min="1" />
                                            <x-input wire:model="batchForm.rest_minutes" label="Rest Between Patrols (minutes)" type="number" min="0" />
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <x-button wire:click="generateBatchSchedule" size="sm">Generate Schedules</x-button>
                                            <x-button wire:click="cancelBatchSchedule" size="sm" variant="secondary">Cancel batch</x-button>
                                        </div>
                                    </section>
                                @endif

                                @forelse ($planForm['schedules'] as $index => $schedule)
                                    <section wire:key="plan-schedule-{{ $index }}" class="card-surface space-y-4 p-4">
                                        <div class="flex items-center justify-between gap-2">
                                            <h3 class="text-sm font-semibold">Patrol Schedule {{ $loop->iteration }}</h3>
                                            <button type="button" wire:click="removeSchedule({{ $index }})" class="table-action-danger">Delete Schedule</button>
                                        </div>
                                        <fieldset>
                                            <legend class="form-label">Patrol days</legend>
                                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                                                @foreach ($days as $day => $name)
                                                    <label class="flex items-center gap-2 text-sm">
                                                        <input type="checkbox" wire:model="planForm.schedules.{{ $index }}.days" value="{{ $day }}">
                                                        {{ $name }}
                                                    </label>
                                                @endforeach
                                            </div>
                                            @error("planForm.schedules.$index.days")
                                                <p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>
                                            @enderror
                                        </fieldset>
                                        <x-select wire:model="planForm.schedules.{{ $index }}.guard_id" label="Guard Name">
                                            <option value="">Unassigned</option>
                                            @foreach ($guards as $guard)
                                                <option value="{{ $guard->id }}">{{ $guard->full_name }}</option>
                                            @endforeach
                                        </x-select>
                                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                            <div class="space-y-2">
                                                <x-input wire:model="planForm.schedules.{{ $index }}.begin_time" label="Begin Time" type="time" required />
                                                <label class="flex items-center gap-2 text-sm">
                                                    <input type="checkbox" wire:model="planForm.schedules.{{ $index }}.begin_next_day"> The next day
                                                </label>
                                            </div>
                                            <div class="space-y-2">
                                                <x-input wire:model="planForm.schedules.{{ $index }}.end_time" label="End Time" type="time" required />
                                                <label class="flex items-center gap-2 text-sm">
                                                    <input type="checkbox" wire:model="planForm.schedules.{{ $index }}.end_next_day"> The next day
                                                </label>
                                            </div>
                                            <x-input wire:model="planForm.schedules.{{ $index }}.patrol_minutes" label="Patrol Time (minutes)" type="number" min="1" max="2880" required />
                                            <x-input wire:model="planForm.schedules.{{ $index }}.rest_minutes" label="Rest Time (minutes)" type="number" min="0" max="2880" required />
                                        </div>
                                    </section>
                                @empty
                                    <div class="card-surface p-8 text-center text-sm text-zinc-500 dark:text-zinc-400">No patrol schedules yet.</div>
                                @endforelse
                                @error('planForm.schedules')
                                    <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                        @else
                            <div class="card-surface mx-auto max-w-md space-y-5 p-5 sm:p-6">
                                <fieldset>
                                    <legend class="form-label">Week Rest</legend>
                                    <div class="mt-2 grid grid-cols-2 gap-2">
                                        @foreach ($days as $day => $name)
                                            <label class="flex items-center gap-2 text-sm">
                                                <input type="checkbox" wire:model="planForm.week_rest" value="{{ $day }}">
                                                {{ $name }}
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                <div class="flex items-end gap-2">
                                    <div class="min-w-0 flex-1">
                                        <x-input wire:model="specialRestDate" label="Special Rest" type="date" :min="$planForm['begin_on']" :max="$planForm['end_on']" />
                                    </div>
                                    <x-button size="sm" variant="secondary" wire:click="addSpecialRest">+ Add Rest</x-button>
                                </div>
                                <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
                                    @forelse ($planForm['special_rest'] as $index => $date)
                                        <li wire:key="plan-rest-{{ $date }}" class="flex items-center justify-between gap-2 py-2 text-sm">
                                            <time datetime="{{ $date }}">{{ $date }}</time>
                                            <button type="button" wire:click="removeSpecialRest({{ $index }})" class="table-action-danger" aria-label="Remove rest date {{ $date }}">Remove</button>
                                        </li>
                                    @empty
                                        <li class="py-4 text-center text-sm text-zinc-500">No special rest dates.</li>
                                    @endforelse
                                </ul>
                                @foreach ($errors->get('planForm.special_rest*') as $messages)
                                    <p class="text-sm text-red-600" role="alert">{{ $messages[0] }}</p>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="mt-6 flex justify-between gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                        <x-button variant="secondary" wire:click="{{ $step === 1 ? 'closePlan' : 'previousStep' }}">
                            {{ $step === 1 ? 'Cancel' : 'Back' }}
                        </x-button>
                        @unless ($batchForm)
                            <x-button type="submit" :loading-text="$step === 4 ? 'Saving…' : 'Loading…'">
                                {{ $step === 4 ? 'Save Plan' : 'Next' }}
                            </x-button>
                        @endunless
                    </div>
                </form>
            </x-modal>
        </div>
    @endif
</div>
