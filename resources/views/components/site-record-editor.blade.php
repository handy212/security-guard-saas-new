@props(['name', 'title', 'action', 'submitLabel', 'uploadTarget' => null, 'submitDisabled' => false])

<div wire:key="site-record-editor-{{ $name }}" x-data x-trap.inert.noscroll="true" @keydown.escape.stop="$wire.closeRecordEditor()">
    <x-modal :title="$title" close-method="closeRecordEditor">
        <form wire:submit="{{ $action }}" class="space-y-4">
            {{ $slot }}

            <div class="flex flex-wrap justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <x-button variant="secondary" wire:click="closeRecordEditor">Cancel</x-button>
                <x-button type="submit" wire:target="{{ $uploadTarget ? $uploadTarget.','.$action : $action }}" :disabled="$submitDisabled">{{ $submitLabel }}</x-button>
            </div>
        </form>
    </x-modal>
</div>
