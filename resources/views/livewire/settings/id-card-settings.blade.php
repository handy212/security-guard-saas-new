<div>
    <x-page-shell compact
        title="ID card settings"
        :breadcrumbs="[
            ['label' => 'Settings', 'href' => route('settings.index')],
            ['label' => 'ID Card'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" href="#id-card-preview">View preview</x-button>
            <x-button type="submit" form="id-card-settings-form" wire:target="save,logoFile,backLogoFile,signatureFile">Save settings</x-button>
        </x-slot:actions>

        <x-sub-sidebar-layout class="settings-workspace id-card-settings-workspace">
            <x-slot:sidebar><x-settings-nav /></x-slot:sidebar>

            <x-flash-status type="success" />

            <div class="id-card-settings-grid">
                <form id="id-card-settings-form" wire:submit="save" class="min-w-0 space-y-4">
                    <nav aria-label="ID card settings sections" class="flex flex-wrap gap-3 text-sm">
                        <a class="page-link" href="#id-card-design">Card design</a>
                        <a class="page-link" href="#id-card-back">Card back</a>
                    </nav>

                    <x-section-card id="id-card-design" title="Card design" compact class="scroll-mt-20">
                        <div class="space-y-5">
                            <div>
                                <label class="form-label">Template style</label>
                                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    @foreach (['modern' => 'Modern', 'minimal' => 'Minimal', 'creative' => 'Creative', 'premium' => 'Premium'] as $value => $label)
                                        <button
                                            type="button"
                                            aria-pressed="{{ $template === $value ? 'true' : 'false' }}"
                                            wire:click="setTemplate('{{ $value }}')"
                                            @class([
                                                'rounded-md border px-2 py-3 text-center text-xs font-semibold transition',
                                                'border-accent-500 bg-accent-50 text-accent-800 dark:border-accent-600 dark:bg-accent-950/40 dark:text-accent-200' => $template === $value,
                                                'border-zinc-200/90 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-zinc-600' => $template !== $value,
                                            ])
                                        >
                                            {{ $label }}
                                        </button>
                                    @endforeach
                                </div>
                                @if ($template === 'premium')
                                    <p class="mt-1.5 text-xs text-amber-700 dark:text-amber-400">Premium is landscape only (horizontal CR80).</p>
                                @endif
                            </div>

                            @if ($template !== 'premium')
                                <div>
                                    <label class="form-label">Card orientation</label>
                                    <div class="mt-2 grid grid-cols-2 gap-2">
                                        @foreach (['portrait' => 'Portrait', 'landscape' => 'Landscape'] as $value => $label)
                                            <button
                                                type="button"
                                                aria-pressed="{{ $orientation === $value ? 'true' : 'false' }}"
                                                wire:click="setOrientation('{{ $value }}')"
                                                @class([
                                                    'rounded-md border px-2 py-3 text-center text-xs font-semibold transition',
                                                    'border-accent-500 bg-accent-50 text-accent-800 dark:border-accent-600 dark:bg-accent-950/40 dark:text-accent-200' => $orientation === $value,
                                                    'border-zinc-200/90 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-zinc-600' => $orientation !== $value,
                                                ])
                                            >
                                                {{ $label }}
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div>
                                <label class="form-label">Theme colors</label>
                                <div class="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-8">
                                    @foreach ($colorPresets as $preset)
                                        <button
                                            type="button"
                                            wire:click="setColor('{{ $preset['primary'] }}', '{{ $preset['dark'] }}')"
                                            @class([
                                                'h-8 w-full rounded-lg border-2 transition',
                                                'border-white ring-2 ring-accent-500 ring-offset-1' => $brandColor === $preset['primary'] && $brandColorDark === $preset['dark'],
                                                'border-transparent hover:scale-105' => $brandColor !== $preset['primary'] || $brandColorDark !== $preset['dark'],
                                            ])
                                            style="background: linear-gradient(135deg, {{ $preset['primary'] }} 50%, {{ $preset['dark'] }} 50%);"
                                            aria-pressed="{{ $brandColor === $preset['primary'] && $brandColorDark === $preset['dark'] ? 'true' : 'false' }}"
                                            title="{{ $preset['label'] ?? $preset['primary'] }}"
                                            aria-label="Use {{ $preset['label'] ?? $preset['primary'] }} color preset"
                                        ></button>
                                    @endforeach
                                </div>
                                <div class="mt-3 grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Primary</label>
                                        <div class="mt-1 flex items-center gap-2">
                                            <input wire:model.live="brandColor" type="color" aria-label="Primary color picker" class="h-9 w-10 cursor-pointer rounded border border-zinc-200 bg-white p-0.5 dark:border-zinc-700">
                                            <input wire:model.live="brandColor" type="text" aria-label="Primary color value" class="form-input min-w-0 text-xs uppercase" maxlength="7">
                                        </div>
                                        @error('brandColor') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Dark shade</label>
                                        <div class="mt-1 flex items-center gap-2">
                                            <input wire:model.live="brandColorDark" type="color" aria-label="Dark color picker" class="h-9 w-10 cursor-pointer rounded border border-zinc-200 bg-white p-0.5 dark:border-zinc-700">
                                            <input wire:model.live="brandColorDark" type="text" aria-label="Dark color value" class="form-input min-w-0 text-xs uppercase" maxlength="7">
                                        </div>
                                        @error('brandColorDark') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                                <button type="button" wire:click="syncDarkFromPrimary" class="page-link mt-2">
                                    Auto-generate dark shade from primary
                                </button>
                            </div>

                            <div>
                                <label class="form-label">Front logo</label>
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">PNG or JPG, max 2 MB. Shown on the card front.</p>
                                <div class="mt-2 flex items-center gap-3">
                                    @if ($logoUrl)
                                        <img src="{{ $logoUrl }}" alt="" class="h-12 max-w-[120px] rounded-lg border border-zinc-200 bg-white object-contain p-1 dark:border-zinc-700">
                                    @else
                                        <div class="flex h-12 w-12 items-center justify-center rounded-lg border border-dashed border-zinc-300 bg-zinc-50 text-[10px] text-zinc-400 dark:border-zinc-700 dark:bg-zinc-900">No logo</div>
                                    @endif
                                    <div class="flex flex-col gap-1">
                                        <input wire:model.live="logoFile" type="file" accept="image/*" aria-label="Upload front logo" class="form-input min-w-0 text-xs">
                                        @if ($logoUrl)
                                            <button type="button" wire:click="removeLogo" class="text-left text-xs font-semibold text-red-600 hover:underline dark:text-red-400">Remove front logo</button>
                                        @endif
                                    </div>
                                </div>
                                <p wire:loading wire:target="logoFile" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400" role="status">Uploading image…</p>
                                @error('logoFile') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>

                            <x-input wire:model.live="tagline" label="Card tagline" placeholder="Employee Identification" />

                        </div>
                    </x-section-card>

                    <x-section-card id="id-card-back" title="Card back" compact class="scroll-mt-20">
                        <div class="space-y-4">
                            <div>
                                <label class="form-label">Back logo (optional)</label>
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Uses the front logo when empty. Upload a different logo for the card back if needed.</p>
                                <div class="mt-2 flex items-center gap-3">
                                    @if ($backLogoUrl)
                                        <img src="{{ $backLogoUrl }}" alt="" class="h-12 max-w-[120px] rounded-lg border border-zinc-200 bg-white object-contain p-1 dark:border-zinc-700">
                                    @else
                                        <div class="flex h-12 w-12 items-center justify-center rounded-lg border border-dashed border-zinc-300 bg-zinc-50 text-[10px] text-zinc-400 dark:border-zinc-700 dark:bg-zinc-900">Default</div>
                                    @endif
                                    <div class="flex flex-col gap-1">
                                        <input wire:model.live="backLogoFile" type="file" accept="image/*" aria-label="Upload back logo" class="form-input min-w-0 text-xs">
                                        @if ($backLogoUrl)
                                            <button type="button" wire:click="removeBackLogo" class="text-left text-xs font-semibold text-red-600 hover:underline dark:text-red-400">Remove back logo</button>
                                        @endif
                                    </div>
                                </div>
                                <p wire:loading wire:target="backLogoFile" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400" role="status">Uploading image…</p>
                                @error('backLogoFile') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="form-label">Authorized signature</label>
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">PNG with a transparent background works best. Empty padding is trimmed automatically. Appears above the signature line on the Premium card back.</p>
                                <div class="mt-2 rounded-md border border-zinc-200/90 bg-zinc-50/80 p-3 dark:border-zinc-800 dark:bg-zinc-900/50">
                                    <div class="flex h-24 items-end justify-center border-b border-slate-400 pb-1 dark:border-slate-500">
                                        @if ($signatureUrl)
                                            <img src="{{ $signatureUrl }}" alt="" class="max-h-[3.5rem] max-w-[70%] object-contain object-bottom">
                                        @else
                                            <span class="pb-1 text-[11px] text-zinc-400">No signature uploaded</span>
                                        @endif
                                    </div>
                                    <p class="mt-1.5 text-center text-[10px] font-bold uppercase tracking-wide text-zinc-500">Authorized signature</p>
                                    <div class="mt-3 flex flex-col gap-1.5">
                                        <input wire:model.live="signatureFile" type="file" accept="image/*" aria-label="Upload authorized signature" class="form-input min-w-0 text-xs">
                                        @if ($signatureUrl)
                                            <button type="button" wire:click="removeSignature" class="text-left text-xs font-semibold text-red-600 hover:underline dark:text-red-400">Remove signature</button>
                                        @endif
                                    </div>
                                </div>
                                <p wire:loading wire:target="signatureFile" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400" role="status">Uploading image…</p>
                                @error('signatureFile') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>

                            <x-textarea wire:model.live="emergencyText" label="Emergency notice" rows="3" placeholder="This card is the property of..." />
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-input wire:model.live="phone" label="Contact phone" type="tel" />
                                <x-input wire:model.live="phoneSecondary" label="Secondary phone" type="tel" />
                                <x-input wire:model.live="email" label="Contact email" type="email" />
                                <x-input wire:model.live="website" label="Website" placeholder="www.example.com" />
                            </div>
                            <x-textarea wire:model.live="address" label="Address" rows="2" />
                        </div>
                    </x-section-card>
                </form>

                <div class="min-w-0 xl:sticky xl:top-4">
                    <x-section-card id="id-card-preview" title="Live preview" compact class="scroll-mt-20"
                        :description="ucfirst($previewBrand['template']).' · '.ucfirst($previewBrand['orientation'])">
                        <div class="mb-4 flex justify-center">
                            <x-segment-control
                                field="previewSide"
                                :active="$previewSide"
                                :options="['front' => 'Front', 'back' => 'Back']"
                            />
                        </div>

                        <div class="rounded-xl bg-zinc-100 p-3 dark:bg-zinc-800">
                            <div class="flex justify-center" wire:key="settings-card-{{ $template }}-{{ $orientation }}-{{ $brandColor }}-{{ $previewSide }}-{{ $existingLogoPath }}-{{ $existingBackLogoPath }}-{{ $existingSignaturePath }}-{{ $logoFile ? 'pending' : 'saved' }}-{{ $backLogoFile ? 'back-pending' : 'back-saved' }}-{{ $signatureFile ? 'sig-pending' : 'sig-saved' }}">
                                <x-guard-id-card-preview
                                    :brand="$previewBrand"
                                    :card="$previewCard"
                                    :side="$previewSide"
                                    :logo-url="$logoUrl"
                                    :back-logo-url="$backLogoUrl"
                                    :signature-url="$signatureUrl"
                                    :qr-svg="$previewQrSvg"
                                />
                            </div>
                        </div>

                        <p class="mt-3 text-center text-xs text-zinc-500 dark:text-zinc-400">Preview uses sample guard details.</p>
                    </x-section-card>
                </div>
            </div>
        </x-sub-sidebar-layout>
    </x-page-shell>
</div>
