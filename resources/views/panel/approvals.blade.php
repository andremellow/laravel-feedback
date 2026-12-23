<div class="space-y-6">
    @include('feedback::panel.header')

    <flux:text>{{ __('feedback::panel.approvals.text') }}</flux:text>

    <ul class="space-y-3">
        @forelse ($drafts as $draft)
            <li>
                <a href="{{ route('feedback.panel.conversation', ['conversation' => $draft->conversation->public_code]) }}" class="block space-y-2 rounded-xl border border-zinc-200 p-4 hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5">
                    <span class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="font-medium">{{ ($segments[$draft->conversation->segment_key] ?? null)?->label ?? $draft->conversation->segment_key }}</span>
                        <span class="text-zinc-500 dark:text-zinc-300">{{ $draft->conversation->lastInbound?->received_at->setTimezone($timezone)->isoFormat('lll') }}</span>
                    </span>
                    <span class="block text-sm whitespace-pre-wrap wrap-anywhere">{{ \Illuminate\Support\Str::limit((string) $draft->body, 200) }}</span>
                    <span class="block text-sm font-medium underline">{{ __('feedback::panel.approvals.read') }}</span>
                </a>
            </li>
        @empty
            <li><flux:text>{{ __('feedback::panel.approvals.none') }}</flux:text></li>
        @endforelse
    </ul>

    @if ($drafts->hasPages())<flux:pagination :paginator="$drafts" />@endif
</div>
