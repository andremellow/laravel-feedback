@use(Andremellow\Feedback\Enums\ConversationStatus)
@use(Andremellow\Feedback\Enums\DraftStatus)
@use(Andremellow\Feedback\Enums\InboundStatus)
@use(Andremellow\Feedback\Enums\OutboundStatus)
@use(Andremellow\Feedback\Enums\SuppressionReason)
@use(Andremellow\Feedback\Models\InboundMessage)
@use(Andremellow\Feedback\Support\PanelLabel)
<div class="feedback-panel" @if ($leaving) wire:poll.5s @endif>
    @include('feedback::panel.header')

    <section class="feedback-card">
        <div class="feedback-row">
            <h2>{{ $segment?->label ?? $conversation->segment_key }}</h2>
            <span class="feedback-badge">{{ __("feedback::panel.conversations.statuses.{$conversation->status->value}") }}</span>
        </div>
        @if ($segment)<p class="feedback-muted">{{ $segment->description }}</p>@endif
        @if ($conversation->recipient->subject_id === null)
            <p class="feedback-muted">{{ __('feedback::panel.conversations.account_gone') }}</p>
        @else
            <p>{{ $contact === null ? __('feedback::panel.conversations.no_contact') : trim($contact->firstName.' <'.$contact->email.'>') }}</p>
        @endif
        @if ($blocked)<span class="feedback-badge feedback-danger">{{ __("feedback::panel.conversations.blocked.{$blocked->value}") }}</span>@endif
    </section>

    @include('feedback::panel.error', ['name' => 'inbound'])
    @include('feedback::panel.error', ['name' => 'outbound'])
    @include('feedback::panel.error', ['name' => 'conversation'])

    <ol class="feedback-thread">
        @foreach ($messages as $message)
            @if ($message instanceof InboundMessage)
                <li wire:key="in-{{ $message->public_code }}" class="feedback-message feedback-in">
                    <div class="feedback-row feedback-muted">
                        <span>{{ __('feedback::panel.conversations.person') }}</span>
                        <span>{{ $message->received_at->setTimezone($timezone)->isoFormat('lll') }}</span>
                        @if ($message->attachment_count > 0)<span class="feedback-badge">{{ __('feedback::panel.conversations.attachment') }}</span>@endif
                        @if ($message->status === InboundStatus::Held)<span class="feedback-badge feedback-warn">{{ __("feedback::panel.conversations.hold.{$message->hold_reason?->value}") }}</span>@endif
                        @if ($message->status === InboundStatus::IgnoredAuto)<span class="feedback-badge">{{ __('feedback::panel.conversations.inbound.ignored_auto') }}</span>@endif
                    </div>
                    <p class="feedback-text">{{ $message->raw_text ?? $message->filtered_text ?? __($message->status === InboundStatus::Held ? 'feedback::panel.conversations.no_text' : 'feedback::panel.conversations.erased') }}</p>
                    @if ($message->status === InboundStatus::Held)
                        <div class="feedback-actions">
                            @if ($message->filtered_text !== null)
                                <button type="button" wire:click="release('{{ $message->public_code }}')" wire:confirm="{{ __('feedback::panel.conversations.release_confirm') }}">{{ __('feedback::panel.conversations.release') }}</button>
                            @endif
                            <button type="button" wire:click="discard('{{ $message->public_code }}')" wire:confirm="{{ __('feedback::panel.conversations.discard_confirm') }}">{{ __('feedback::panel.conversations.discard') }}</button>
                        </div>
                    @endif
                </li>
            @else
                <li wire:key="out-{{ $message->public_code }}" class="feedback-message feedback-out">
                    <div class="feedback-row feedback-muted">
                        <span>{{ __('feedback::panel.conversations.us') }}</span>
                        <span>{{ ($message->sent_at ?? $message->created_at)->setTimezone($timezone)->isoFormat('lll') }}</span>
                        @if ($message->bounced_at)
                            <span class="feedback-badge feedback-danger">{{ __('feedback::panel.conversations.bounced') }}</span>
                        @elseif ($message->delivered_at)
                            <span class="feedback-badge feedback-ok">{{ __('feedback::panel.conversations.delivered') }}</span>
                        @else
                            <span class="feedback-badge {{ $message->status === OutboundStatus::Sent ? '' : 'feedback-warn' }}">{{ __("feedback::panel.conversations.outbound.{$message->status->value}") }}</span>
                        @endif
                    </div>
                    <p class="feedback-text">{{ $message->body ?? __('feedback::panel.conversations.erased') }}</p>
                    @if ($message->status === OutboundStatus::NeedsReview)
                        <p>{{ __('feedback::panel.conversations.uncertain', ['code' => $message->public_code]) }}</p>
                        <div class="feedback-actions">
                            <button type="button" wire:click="resolve('{{ $message->public_code }}', true)" wire:confirm="{{ __('feedback::panel.conversations.left_confirm') }}">{{ __('feedback::panel.conversations.left') }}</button>
                            <button type="button" wire:click="resolve('{{ $message->public_code }}', false)" wire:confirm="{{ __('feedback::panel.conversations.did_not_leave_confirm') }}">{{ __('feedback::panel.conversations.did_not_leave') }}</button>
                        </div>
                    @elseif ($message->status === OutboundStatus::Failed)
                        <p>{{ __('feedback::panel.conversations.refused', ['reason' => PanelLabel::code($message->failure_code)]) }}</p>
                        @if ($message->draft?->status === DraftStatus::Approved)
                            <button type="button" wire:click="resolve('{{ $message->public_code }}', false)">{{ __('feedback::panel.conversations.offer_again') }}</button>
                        @endif
                    @endif
                </li>
            @endif
        @endforeach
    </ol>

    @include('feedback::panel.error', ['name' => 'draft'])
    @if ($withdrawn !== null)
        <div class="feedback-notice" role="status">
            <strong>{{ __('feedback::panel.approvals.withdrawn') }}</strong>
            <p>{{ __('feedback::panel.approvals.withdrawn_text') }}</p>
            <p class="feedback-text">{{ $withdrawn }}</p>
        </div>
    @endif
    @if ($draft !== null && ($draft->status === DraftStatus::Proposed || $leaving))
        <section wire:key="draft-{{ $draft->public_code }}" class="feedback-card">
            <div class="feedback-row">
                <h2>{{ __($leaving ? 'feedback::panel.approvals.leaving' : 'feedback::panel.approvals.waiting') }}</h2>
                <span class="feedback-badge">{{ __("feedback::panel.approvals.authors.{$draft->author_type->value}") }}</span>
            </div>
            @if (! $leaving && $draft->message?->failure_code)
                <p class="feedback-notice">{{ __('feedback::panel.approvals.did_not_leave', ['reason' => PanelLabel::code($draft->message->failure_code)]) }}</p>
            @endif

            @if ($form->draft === $draft->public_code)
                <form wire:submit="saveEdit">
                    <label>
                        {{ __('feedback::panel.approvals.text_label') }}
                        <textarea wire:model="form.body" rows="8"></textarea>
                    </label>
                    <p class="feedback-muted">{{ __('feedback::panel.approvals.text_rules') }}</p>
                    @include('feedback::panel.error', ['name' => 'body'])
                    @include('feedback::panel.error', ['name' => 'form.body'])
                    <div class="feedback-actions">
                        <button type="submit" class="feedback-primary">{{ __('feedback::panel.approvals.save_edit') }}</button>
                        <button type="button" wire:click="stopEditing">{{ __('feedback::panel.approvals.cancel_edit') }}</button>
                    </div>
                </form>
            @else
                <p class="feedback-text">{{ $draft->body }}</p>
                <div class="feedback-actions">
                    @unless ($leaving)
                        <button type="button" class="feedback-primary" wire:click="approve('{{ $draft->public_code }}', '{{ $draft->body_hash }}')">{{ __('feedback::panel.approvals.approve') }}</button>
                        <button type="button" wire:click="edit">{{ __('feedback::panel.approvals.edit') }}</button>
                    @endunless
                    <button type="button" wire:click="reject('{{ $draft->public_code }}')" wire:confirm="{{ __('feedback::panel.approvals.reject_confirm') }}">{{ __($leaving ? 'feedback::panel.approvals.take_back' : 'feedback::panel.approvals.reject') }}</button>
                </div>
            @endif
        </section>
    @endif

    <div class="feedback-actions">
        @if ($conversation->recipient->subject_id !== null && $blocked !== SuppressionReason::Manual)
            <button type="button" class="feedback-danger" wire:click="stop" wire:confirm="{{ __('feedback::panel.conversations.stop_confirm') }}">{{ __('feedback::panel.conversations.stop') }}</button>
        @endif
        @if ($conversation->status !== ConversationStatus::Closed)
            <button type="button" wire:click="close" wire:confirm="{{ __('feedback::panel.conversations.close_confirm') }}">{{ __('feedback::panel.conversations.close') }}</button>
        @endif
    </div>
</div>
