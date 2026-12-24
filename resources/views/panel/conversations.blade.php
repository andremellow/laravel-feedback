<div class="feedback-panel">
    @include('feedback::panel.header')

    <nav class="feedback-filters" aria-label="{{ __('feedback::panel.conversations.filter') }}">
        @foreach ($filters as $filter)
            <a href="{{ route('feedback.panel.conversations', ['filter' => $filter->value]) }}" class="feedback-button {{ $filter === $current ? 'feedback-primary' : '' }}" @if ($filter === $current) aria-current="page" @endif>{{ __("feedback::panel.conversations.filters.{$filter->value}") }}</a>
        @endforeach
    </nav>
    <p class="feedback-muted">{{ __("feedback::panel.conversations.filter_texts.{$current->value}") }}</p>

    <ul class="feedback-list">
        @forelse ($conversations as $conversation)
            <li wire:key="conversation-{{ $conversation->public_code }}">
                <a href="{{ route('feedback.panel.conversation', ['conversation' => $conversation->public_code]) }}">
                    <span class="feedback-row">
                        <span>{{ ($segments[$conversation->segment_key] ?? null)?->label ?? $conversation->segment_key }}</span>
                        <span class="feedback-muted">{{ $conversation->lastInbound ? __('feedback::panel.conversations.wrote', ['when' => $conversation->lastInbound->received_at->setTimezone($timezone)->isoFormat('lll')]) : __('feedback::panel.conversations.no_answer') }}</span>
                    </span>
                    <span class="feedback-row">
                        <span class="feedback-badge">{{ __("feedback::panel.conversations.statuses.{$conversation->status->value}") }}</span>
                        @if ($conversation->open_draft_exists)<span class="feedback-badge">{{ __('feedback::panel.conversations.has_draft') }}</span>@endif
                        @if ($conversation->has_held)<span class="feedback-badge feedback-warn">{{ __('feedback::panel.conversations.has_held') }}</span>@endif
                        @if ($conversation->has_undecided)<span class="feedback-badge feedback-danger">{{ __('feedback::panel.conversations.has_undecided') }}</span>@endif
                    </span>
                </a>
            </li>
        @empty
            <li class="feedback-muted">{{ __('feedback::panel.conversations.none') }}</li>
        @endforelse
    </ul>

    @include('feedback::panel.pagination', ['paginator' => $conversations])

    @if ($loose !== null)
        <section>
            <h2>{{ __('feedback::panel.conversations.loose') }}</h2>
            <p class="feedback-muted">{{ __('feedback::panel.conversations.loose_text') }}</p>
            @include('feedback::panel.error', ['name' => 'inbound'])
            @if ($lost)
                <button type="button" wire:click="fetchAgain">{{ __('feedback::panel.conversations.fetch_again') }}</button>
            @endif
            @forelse ($loose as $message)
                <article wire:key="loose-{{ $message->public_code }}" class="feedback-card">
                    <div class="feedback-row">
                        <span>{{ $message->received_at->setTimezone($timezone)->isoFormat('lll') }}</span>
                        <span class="feedback-badge feedback-warn">{{ __($message->hold_reason ? "feedback::panel.conversations.hold.{$message->hold_reason->value}" : "feedback::panel.conversations.inbound.{$message->status->value}") }}</span>
                        @if ($message->attachment_count > 0)<span class="feedback-badge">{{ __('feedback::panel.conversations.attachment') }}</span>@endif
                    </div>
                    @if ($message->raw_text !== null)<p class="feedback-text">{{ $message->raw_text }}</p>@endif
                    @if ($message->status !== \Andremellow\Feedback\Enums\InboundStatus::Received)
                        <button type="button" wire:click="discard('{{ $message->public_code }}')" wire:confirm="{{ __('feedback::panel.conversations.discard_confirm') }}">{{ __('feedback::panel.conversations.discard') }}</button>
                    @endif
                </article>
            @empty
                <p class="feedback-muted">{{ __('feedback::panel.conversations.no_loose') }}</p>
            @endforelse
            @include('feedback::panel.pagination', ['paginator' => $loose])
        </section>
    @endif
</div>
