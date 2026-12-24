<div class="feedback-panel">
    @include('feedback::panel.header')

    @foreach ($without as $group)
        <div class="feedback-notice" role="status">
            <strong>{{ __('feedback::panel.templates.missing', ['group' => $group->label]) }}</strong>
            <p><a href="{{ route('feedback.panel.templates.new', ['key' => $group->templateKey]) }}">{{ __('feedback::panel.templates.write', ['key' => $group->templateKey]) }}</a></p>
        </div>
    @endforeach

    <p><a class="feedback-button feedback-primary" href="{{ route('feedback.panel.templates.new') }}">{{ __('feedback::panel.templates.new') }}</a></p>

    <ul class="feedback-list">
        @forelse ($templates as $template)
            <li>
                <a href="{{ route('feedback.panel.template', ['template' => $template->id]) }}">
                    <span class="feedback-row">
                        <span>{{ $template->key }}</span>
                        <span class="feedback-badge">{{ $template->locale }}</span>
                        @if ($template->publishedVersion)<span class="feedback-badge feedback-ok">{{ __('feedback::panel.templates.in_use', ['version' => $template->publishedVersion->version]) }}</span>@endif
                        @if ($template->draftVersion)<span class="feedback-badge feedback-warn">{{ __('feedback::panel.templates.draft') }}</span>@endif
                    </span>
                    <span class="feedback-muted">{{ ($template->draftVersion ?? $template->publishedVersion)?->subject ?: __('feedback::panel.templates.no_subject') }}</span>
                    @if ($template->purpose)<span class="feedback-muted">{{ $template->purpose }}</span>@endif
                </a>
            </li>
        @empty
            <li class="feedback-muted">{{ __('feedback::panel.templates.none') }}</li>
        @endforelse
    </ul>

    @include('feedback::panel.pagination', ['paginator' => $templates])
</div>
