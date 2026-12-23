<header class="space-y-4">
    <flux:navbar scrollable class="border-b border-zinc-200 dark:border-white/10" aria-label="{{ __('feedback::panel.title') }}">
        <flux:navbar.item :href="route('feedback.panel.overview')" :current="request()->routeIs('feedback.panel.overview')">{{ __('feedback::panel.nav.overview') }}</flux:navbar.item>
        <flux:navbar.item :href="route('feedback.panel.conversations')" :current="request()->routeIs('feedback.panel.conversation*')">{{ __('feedback::panel.nav.conversations') }}</flux:navbar.item>
        <flux:navbar.item :href="route('feedback.panel.approvals')" :current="request()->routeIs('feedback.panel.approvals')">{{ __('feedback::panel.nav.approvals') }}</flux:navbar.item>
        <flux:navbar.item :href="route('feedback.panel.templates')" :current="request()->routeIs('feedback.panel.template*')">{{ __('feedback::panel.nav.templates') }}</flux:navbar.item>
    </flux:navbar>

    <flux:heading size="xl" level="1">{{ $title }}</flux:heading>

    <div aria-live="polite">
        @if ($notice)
            <flux:callout variant="success" icon="check-circle" :heading="$notice" />
        @endif
    </div>
</header>
