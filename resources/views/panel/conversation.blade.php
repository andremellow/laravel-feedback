@use(Andremellow\Feedback\Enums\ConversationStatus)
@use(Andremellow\Feedback\Enums\DraftStatus)
@use(Andremellow\Feedback\Enums\InboundStatus)
@use(Andremellow\Feedback\Enums\OutboundStatus)
@use(Andremellow\Feedback\Enums\SuppressionReason)
@use(Andremellow\Feedback\Models\InboundMessage)
@use(Andremellow\Feedback\Support\PanelLabel)
<div class="space-y-6" @if ($leaving) wire:poll.5s @endif>
    @include('feedback::panel.header')

    <flux:card class="space-y-2">
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading level="2">{{ $segment?->label ?? $conversation->segment_key }}</flux:heading>
            <flux:badge size="sm">{{ __("feedback::panel.conversations.statuses.{$conversation->status->value}") }}</flux:badge>
        </div>
        @if ($segment)<flux:text>{{ $segment->description }}</flux:text>@endif
        @if ($conversation->recipient->subject_id === null)
            <flux:text>{{ __('feedback::panel.conversations.account_gone') }}</flux:text>
        @else
            <p class="text-sm wrap-anywhere">{{ $contact === null ? __('feedback::panel.conversations.no_contact') : trim($contact->firstName.' <'.$contact->email.'>') }}</p>
        @endif
        @if ($blocked)<flux:badge size="sm" color="red">{{ __("feedback::panel.conversations.blocked.{$blocked->value}") }}</flux:badge>@endif
    </flux:card>

    <flux:error name="inbound" />
    <flux:error name="outbound" />
    <flux:error name="conversation" />

    <ol class="space-y-4">
        @foreach ($messages as $message)
            @if ($message instanceof InboundMessage)
                <li wire:key="in-{{ $message->public_code }}" class="me-6 space-y-2 rounded-xl border border-zinc-200 bg-zinc-50 p-4 sm:me-16 dark:border-white/10 dark:bg-white/5">
                    <div class="flex flex-wrap items-center gap-2 text-sm text-zinc-500 dark:text-zinc-300">
                        <span class="font-medium">{{ __('feedback::panel.conversations.person') }}</span>
                        <span>{{ $message->received_at->setTimezone($timezone)->isoFormat('lll') }}</span>
                        @if ($message->attachment_count > 0)<flux:badge size="sm" icon="paper-clip">{{ __('feedback::panel.conversations.attachment') }}</flux:badge>@endif
                        @if ($message->status === InboundStatus::Held)<flux:badge size="sm" color="yellow">{{ __("feedback::panel.conversations.hold.{$message->hold_reason?->value}") }}</flux:badge>@endif
                        @if ($message->status === InboundStatus::IgnoredAuto)<flux:badge size="sm">{{ __('feedback::panel.conversations.inbound.ignored_auto') }}</flux:badge>@endif
                    </div>
                    <p class="text-sm whitespace-pre-wrap wrap-anywhere">{{ $message->raw_text ?? $message->filtered_text ?? __($message->status === InboundStatus::Held ? 'feedback::panel.conversations.no_text' : 'feedback::panel.conversations.erased') }}</p>
                    @if ($message->status === InboundStatus::Held)
                        <div class="flex flex-wrap gap-2">
                            @if ($message->filtered_text !== null)
                                <flux:button size="sm" wire:click="release('{{ $message->public_code }}')" wire:confirm="{{ __('feedback::panel.conversations.release_confirm') }}">{{ __('feedback::panel.conversations.release') }}</flux:button>
                            @endif
                            <flux:button size="sm" wire:click="discard('{{ $message->public_code }}')" wire:confirm="{{ __('feedback::panel.conversations.discard_confirm') }}">{{ __('feedback::panel.conversations.discard') }}</flux:button>
                        </div>
                    @endif
                </li>
            @else
                <li wire:key="out-{{ $message->public_code }}" class="ms-6 space-y-2 rounded-xl border border-zinc-200 p-4 sm:ms-16 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-2 text-sm text-zinc-500 dark:text-zinc-300">
                        <span class="font-medium">{{ __('feedback::panel.conversations.us') }}</span>
                        <span>{{ ($message->sent_at ?? $message->created_at)->setTimezone($timezone)->isoFormat('lll') }}</span>
                        @if ($message->bounced_at)
                            <flux:badge size="sm" color="red">{{ __('feedback::panel.conversations.bounced') }}</flux:badge>
                        @elseif ($message->delivered_at)
                            <flux:badge size="sm" color="green">{{ __('feedback::panel.conversations.delivered') }}</flux:badge>
                        @else
                            <flux:badge size="sm" :color="$message->status === OutboundStatus::Sent ? 'zinc' : 'yellow'">{{ __("feedback::panel.conversations.outbound.{$message->status->value}") }}</flux:badge>
                        @endif
                    </div>
                    <p class="text-sm whitespace-pre-wrap wrap-anywhere">{{ $message->body ?? __('feedback::panel.conversations.erased') }}</p>
                    @if ($message->status === OutboundStatus::NeedsReview)
                        <flux:text>{{ __('feedback::panel.conversations.uncertain', ['code' => $message->public_code]) }}</flux:text>
                        <div class="flex flex-wrap gap-2">
                            <flux:button size="sm" wire:click="resolve('{{ $message->public_code }}', true)" wire:confirm="{{ __('feedback::panel.conversations.left_confirm') }}">{{ __('feedback::panel.conversations.left') }}</flux:button>
                            <flux:button size="sm" wire:click="resolve('{{ $message->public_code }}', false)" wire:confirm="{{ __('feedback::panel.conversations.did_not_leave_confirm') }}">{{ __('feedback::panel.conversations.did_not_leave') }}</flux:button>
                        </div>
                    @elseif ($message->status === OutboundStatus::Failed)
                        <flux:text>{{ __('feedback::panel.conversations.refused', ['reason' => PanelLabel::code($message->failure_code)]) }}</flux:text>
                        @if ($message->draft?->status === DraftStatus::Approved)
                            <flux:button size="sm" wire:click="resolve('{{ $message->public_code }}', false)">{{ __('feedback::panel.conversations.offer_again') }}</flux:button>
                        @endif
                    @endif
                </li>
            @endif
        @endforeach
    </ol>

    <flux:error name="draft" />
    @if ($withdrawn !== null)
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('feedback::panel.approvals.withdrawn')">
            <flux:callout.text>{{ __('feedback::panel.approvals.withdrawn_text') }}</flux:callout.text>
            <p class="text-sm whitespace-pre-wrap wrap-anywhere">{{ $withdrawn }}</p>
        </flux:callout>
    @endif
    @if ($draft !== null && ($draft->status === DraftStatus::Proposed || $leaving))
        <section wire:key="draft-{{ $draft->public_code }}" class="space-y-4 rounded-xl border border-zinc-300 p-4 sm:p-6 dark:border-white/20">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading level="2">{{ __($leaving ? 'feedback::panel.approvals.leaving' : 'feedback::panel.approvals.waiting') }}</flux:heading>
                <flux:badge size="sm">{{ __("feedback::panel.approvals.authors.{$draft->author_type->value}") }}</flux:badge>
            </div>
            @if (! $leaving && $draft->message?->failure_code)
                <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('feedback::panel.approvals.did_not_leave', ['reason' => PanelLabel::code($draft->message->failure_code)])" />
            @endif

            @if ($form->draft === $draft->public_code)
                <form wire:submit="saveEdit" class="space-y-4">
                    <div>
                        <flux:textarea wire:model="form.body" :label="__('feedback::panel.approvals.text_label')" :description="__('feedback::panel.approvals.text_rules')" rows="8" />
                        <flux:error name="body" />
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <flux:button type="submit" variant="primary">{{ __('feedback::panel.approvals.save_edit') }}</flux:button>
                        <flux:button wire:click="stopEditing">{{ __('feedback::panel.approvals.cancel_edit') }}</flux:button>
                    </div>
                </form>
            @else
                <p class="whitespace-pre-wrap wrap-anywhere">{{ $draft->body }}</p>
                <div class="flex flex-col gap-3 sm:flex-row">
                    @unless ($leaving)
                        <flux:button wire:click="approve('{{ $draft->public_code }}', '{{ $draft->body_hash }}')" variant="primary">{{ __('feedback::panel.approvals.approve') }}</flux:button>
                        <flux:button wire:click="edit">{{ __('feedback::panel.approvals.edit') }}</flux:button>
                    @endunless
                    <flux:button wire:click="reject('{{ $draft->public_code }}')" wire:confirm="{{ __('feedback::panel.approvals.reject_confirm') }}">{{ __($leaving ? 'feedback::panel.approvals.take_back' : 'feedback::panel.approvals.reject') }}</flux:button>
                </div>
            @endif
        </section>
    @endif

    <flux:separator />
    <div class="flex flex-col gap-3 sm:flex-row">
        @if ($conversation->recipient->subject_id !== null && $blocked !== SuppressionReason::Manual)
            <flux:button wire:click="stop" wire:confirm="{{ __('feedback::panel.conversations.stop_confirm') }}" variant="danger">{{ __('feedback::panel.conversations.stop') }}</flux:button>
        @endif
        @if ($conversation->status !== ConversationStatus::Closed)
            <flux:button wire:click="close" wire:confirm="{{ __('feedback::panel.conversations.close_confirm') }}">{{ __('feedback::panel.conversations.close') }}</flux:button>
        @endif
    </div>
</div>
