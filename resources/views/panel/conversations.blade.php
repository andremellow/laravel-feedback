<div class="space-y-6">
    @include('feedback::panel.header')

    <nav class="flex flex-wrap gap-2" aria-label="{{ __('feedback::panel.conversations.filter') }}">
        @foreach ($filters as $filter)
            <flux:button size="sm" :href="route('feedback.panel.conversations', ['filter' => $filter->value])" :variant="$filter === $current ? 'primary' : 'outline'" :aria-current="$filter === $current ? 'page' : null">{{ __("feedback::panel.conversations.filters.{$filter->value}") }}</flux:button>
        @endforeach
    </nav>
    <flux:text>{{ __("feedback::panel.conversations.filter_texts.{$current->value}") }}</flux:text>

    <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($conversations as $conversation)
            <li wire:key="conversation-{{ $conversation->public_code }}">
                <a href="{{ route('feedback.panel.conversation', ['conversation' => $conversation->public_code]) }}" class="block space-y-2 p-4 hover:bg-zinc-50 dark:hover:bg-white/5">
                    <span class="flex flex-wrap justify-between gap-x-4 gap-y-1">
                        <span class="font-medium">{{ ($segments[$conversation->segment_key] ?? null)?->label ?? $conversation->segment_key }}</span>
                        <span class="text-sm text-zinc-500 dark:text-zinc-300">{{ $conversation->lastInbound ? __('feedback::panel.conversations.wrote', ['when' => $conversation->lastInbound->received_at->setTimezone($timezone)->isoFormat('lll')]) : __('feedback::panel.conversations.no_answer') }}</span>
                    </span>
                    <span class="flex flex-wrap gap-2">
                        <flux:badge size="sm">{{ __("feedback::panel.conversations.statuses.{$conversation->status->value}") }}</flux:badge>
                        @if ($conversation->open_draft_exists)<flux:badge size="sm" color="blue">{{ __('feedback::panel.conversations.has_draft') }}</flux:badge>@endif
                        @if ($conversation->has_held)<flux:badge size="sm" color="yellow">{{ __('feedback::panel.conversations.has_held') }}</flux:badge>@endif
                        @if ($conversation->has_undecided)<flux:badge size="sm" color="red">{{ __('feedback::panel.conversations.has_undecided') }}</flux:badge>@endif
                    </span>
                </a>
            </li>
        @empty
            <li class="p-4 text-sm">{{ __('feedback::panel.conversations.none') }}</li>
        @endforelse
    </ul>

    @if ($conversations->hasPages())<flux:pagination :paginator="$conversations" />@endif

    @if ($loose !== null)
        <section class="space-y-3">
            <flux:heading size="lg" level="2">{{ __('feedback::panel.conversations.loose') }}</flux:heading>
            <flux:text>{{ __('feedback::panel.conversations.loose_text') }}</flux:text>
            <flux:error name="inbound" />
            @if ($lost)
                <flux:button wire:click="fetchAgain">{{ __('feedback::panel.conversations.fetch_again') }}</flux:button>
            @endif
            @forelse ($loose as $message)
                <div wire:key="loose-{{ $message->public_code }}" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span>{{ $message->received_at->setTimezone($timezone)->isoFormat('lll') }}</span>
                        <flux:badge size="sm" color="yellow">{{ __($message->hold_reason ? "feedback::panel.conversations.hold.{$message->hold_reason->value}" : "feedback::panel.conversations.inbound.{$message->status->value}") }}</flux:badge>
                        @if ($message->attachment_count > 0)<flux:badge size="sm" icon="paper-clip">{{ __('feedback::panel.conversations.attachment') }}</flux:badge>@endif
                    </div>
                    @if ($message->raw_text !== null)<p class="text-sm whitespace-pre-wrap wrap-anywhere">{{ $message->raw_text }}</p>@endif
                    @if ($message->status !== \Andremellow\Feedback\Enums\InboundStatus::Received)
                        <flux:button size="sm" wire:click="discard('{{ $message->public_code }}')" wire:confirm="{{ __('feedback::panel.conversations.discard_confirm') }}">{{ __('feedback::panel.conversations.discard') }}</flux:button>
                    @endif
                </div>
            @empty
                <flux:text>{{ __('feedback::panel.conversations.no_loose') }}</flux:text>
            @endforelse
            @if ($loose->hasPages())<flux:pagination :paginator="$loose" />@endif
        </section>
    @endif
</div>
