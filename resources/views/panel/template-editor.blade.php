<div class="feedback-panel">
    @include('feedback::panel.header')

    <form wire:submit="save" class="feedback-panel">
        @if ($template === null)
            <div class="feedback-row">
                <label>
                    {{ __('feedback::panel.templates.key') }}
                    <input wire:model="form.key" autocapitalize="none" autocomplete="off">
                    <span class="feedback-muted">{{ __('feedback::panel.templates.key_text') }}</span>
                </label>
                @include('feedback::panel.error', ['name' => 'key'])
                @include('feedback::panel.error', ['name' => 'form.key'])
                <label>
                    {{ __('feedback::panel.templates.locale') }}
                    <input wire:model="form.locale" autocapitalize="none" autocomplete="off">
                    <span class="feedback-muted">{{ __('feedback::panel.templates.locale_text') }}</span>
                </label>
                @include('feedback::panel.error', ['name' => 'locale'])
                @include('feedback::panel.error', ['name' => 'form.locale'])
            </div>
            <label>
                {{ __('feedback::panel.templates.purpose') }}
                <input wire:model="form.purpose">
            </label>
            @include('feedback::panel.error', ['name' => 'purpose'])
            @include('feedback::panel.error', ['name' => 'form.purpose'])
        @else
            <div class="feedback-row">
                <span>{{ $template->key }}</span>
                <span class="feedback-badge">{{ $template->locale }}</span>
                @if ($template->publishedVersion)<span class="feedback-badge feedback-ok">{{ __('feedback::panel.templates.in_use', ['version' => $template->publishedVersion->version]) }}</span>@endif
                @if ($template->draftVersion)<span class="feedback-badge feedback-warn">{{ __('feedback::panel.templates.draft') }}</span>@endif
            </div>
            @if ($template->publishedVersion)
                <p class="feedback-muted">{{ __('feedback::panel.templates.fixed') }}</p>
            @endif
        @endif

        <label>
            {{ __('feedback::panel.templates.subject') }}
            <input wire:model.live.debounce.500ms="form.subject">
        </label>
        @include('feedback::panel.error', ['name' => 'subject'])
        @include('feedback::panel.error', ['name' => 'form.subject'])
        <label>
            {{ __('feedback::panel.templates.body') }}
            <textarea wire:model.live.debounce.500ms="form.body" rows="12"></textarea>
            <span class="feedback-muted">{{ __('feedback::panel.templates.body_text', ['marker' => $marker]) }}</span>
        </label>
        @include('feedback::panel.error', ['name' => 'body'])
        @include('feedback::panel.error', ['name' => 'form.body'])

        <section class="feedback-card">
            <h2>{{ __('feedback::panel.templates.preview') }}</h2>
            <p>{{ $form->subject ?: __('feedback::panel.templates.no_subject') }}</p>
            <p class="feedback-text">{{ $preview }}</p>
        </section>

        @include('feedback::panel.error', ['name' => 'test'])
        @include('feedback::panel.odkey')
        <div class="feedback-actions">
            <button type="submit">{{ __('feedback::panel.templates.save') }}</button>
            <button type="button" wire:click="test">{{ __('feedback::panel.templates.test') }}</button>
            <button type="button" class="feedback-primary" wire:click="publish" @disabled($this->odkeyApproval) wire:confirm="{{ __('feedback::panel.templates.publish_confirm') }}">{{ __('feedback::panel.templates.publish') }}</button>
        </div>
    </form>
</div>
