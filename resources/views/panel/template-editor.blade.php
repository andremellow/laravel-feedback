<div class="space-y-6">
    @include('feedback::panel.header')

    <form wire:submit="save" class="space-y-6">
        @if ($template === null)
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:input wire:model="form.key" :label="__('feedback::panel.templates.key')" :description="__('feedback::panel.templates.key_text')" autocapitalize="none" autocomplete="off" />
                    <flux:error name="key" />
                </div>
                <flux:input wire:model="form.locale" :label="__('feedback::panel.templates.locale')" :description="__('feedback::panel.templates.locale_text')" autocapitalize="none" autocomplete="off" />
            </div>
            <flux:input wire:model="form.purpose" :label="__('feedback::panel.templates.purpose')" />
        @else
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-medium">{{ $template->key }}</span>
                <flux:badge size="sm">{{ $template->locale }}</flux:badge>
                @if ($template->publishedVersion)<flux:badge size="sm" color="green">{{ __('feedback::panel.templates.in_use', ['version' => $template->publishedVersion->version]) }}</flux:badge>@endif
                @if ($template->draftVersion)<flux:badge size="sm" color="yellow">{{ __('feedback::panel.templates.draft') }}</flux:badge>@endif
            </div>
            @if ($template->publishedVersion)
                <flux:text>{{ __('feedback::panel.templates.fixed') }}</flux:text>
            @endif
        @endif

        <div>
            <flux:input wire:model.live.debounce.500ms="form.subject" :label="__('feedback::panel.templates.subject')" />
            <flux:error name="subject" />
        </div>
        <div>
            <flux:textarea wire:model.live.debounce.500ms="form.body" :label="__('feedback::panel.templates.body')" :description="__('feedback::panel.templates.body_text', ['marker' => $marker])" rows="12" />
            <flux:error name="body" />
        </div>

        <flux:card class="space-y-2">
            <flux:heading level="2">{{ __('feedback::panel.templates.preview') }}</flux:heading>
            <p class="font-medium wrap-anywhere">{{ $form->subject ?: __('feedback::panel.templates.no_subject') }}</p>
            <p class="text-sm whitespace-pre-wrap wrap-anywhere">{{ $preview }}</p>
        </flux:card>

        <flux:error name="test" />
        <div class="flex flex-col gap-3 sm:flex-row">
            <flux:button type="submit">{{ __('feedback::panel.templates.save') }}</flux:button>
            <flux:button wire:click="test">{{ __('feedback::panel.templates.test') }}</flux:button>
            <flux:button wire:click="publish" wire:confirm="{{ __('feedback::panel.templates.publish_confirm') }}" variant="primary">{{ __('feedback::panel.templates.publish') }}</flux:button>
        </div>
    </form>
</div>
