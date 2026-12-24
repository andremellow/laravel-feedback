<div class="feedback-panel">
    @include('feedback::panel.header')

    <p class="feedback-muted">{{ __('feedback::panel.approvals.text') }}</p>

    <ul class="feedback-list">
        @forelse ($drafts as $draft)
            <li>
                <a href="{{ route('feedback.panel.conversation', ['conversation' => $draft->conversation->public_code]) }}">
                    <span class="feedback-row">
                        <span>{{ ($segments[$draft->conversation->segment_key] ?? null)?->label ?? $draft->conversation->segment_key }}</span>
                        <span class="feedback-muted">{{ $draft->conversation->lastInbound?->received_at->setTimezone($timezone)->isoFormat('lll') }}</span>
                    </span>
                    <span class="feedback-text">{{ \Illuminate\Support\Str::limit((string) $draft->body, 200) }}</span>
                    <span>{{ __('feedback::panel.approvals.read') }}</span>
                </a>
            </li>
        @empty
            <li class="feedback-muted">{{ __('feedback::panel.approvals.none') }}</li>
        @endforelse
    </ul>

    @include('feedback::panel.pagination', ['paginator' => $drafts])
</div>
