<div class="feedback-panel">
    @include('feedback::panel.header')

    <section class="feedback-card">
        <h2>{{ __('feedback::panel.security.iphone') }}</h2>
        <p class="feedback-muted">{{ __('feedback::panel.security.iphone_text') }}</p>
        <x-odkey::devices />
    </section>
</div>
