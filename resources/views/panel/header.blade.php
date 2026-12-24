<header class="feedback-header">
    @unless ($embedded)
        <nav class="feedback-nav" aria-label="{{ __('feedback::panel.title') }}">
            @foreach ($panelItems as $item)
                <a href="{{ $item->url }}" @if ($item->active) aria-current="page" @endif>{{ $item->label }}</a>
            @endforeach
        </nav>
        <h1>{{ $title }}</h1>
    @endunless

    <div aria-live="polite">
        @if ($notice)
            <p class="feedback-notice feedback-ok" role="status">{{ $notice }}</p>
        @endif
    </div>
</header>
