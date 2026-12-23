<div class="space-y-8">
    @include('feedback::panel.header')

    @if ($overview['quota_alert'])
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="__('feedback::panel.overview.quota_alert')">
            <flux:callout.text>{{ __('feedback::panel.overview.quota_alert_text') }}</flux:callout.text>
        </flux:callout>
    @endif

    <flux:card class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg" level="2">
                {{ __('feedback::panel.sending.title') }}
                <flux:badge :color="$overview['sending_enabled'] ? 'green' : 'zinc'" class="ms-2">{{ __($overview['sending_enabled'] ? 'feedback::panel.sending.on' : 'feedback::panel.sending.off') }}</flux:badge>
            </flux:heading>
            @if ($overview['sending_enabled'])
                <flux:button wire:click="turnOff" variant="danger">{{ __('feedback::panel.sending.turn_off') }}</flux:button>
            @else
                <flux:button wire:click="turnOn" wire:confirm="{{ __('feedback::panel.sending.turn_on_confirm') }}" variant="primary">{{ __('feedback::panel.sending.turn_on') }}</flux:button>
            @endif
        </div>
        <flux:text>{{ __($overview['sending_enabled'] ? 'feedback::panel.sending.on_text' : 'feedback::panel.sending.off_text') }}</flux:text>
        <flux:error name="sending" />

        @if ($missing !== [])
            <flux:text>{{ __('feedback::panel.sending.missing', ['keys' => implode(', ', $missing)]) }}</flux:text>
        @endif
        @unless ($receives)
            <flux:text>{{ __('feedback::panel.sending.cannot_receive') }}</flux:text>
        @endunless

        <flux:text>
            @if ($lastRun === null)
                {{ __('feedback::panel.overview.never_ran') }}
            @else
                {{ __(($lastRun->meta['mode'] ?? null) === 'live' ? 'feedback::panel.overview.last_live' : 'feedback::panel.overview.last_simulated', [
                    'when' => $lastRun->created_at->setTimezone($timezone)->isoFormat('lll'),
                    'group' => $lastRun->subject_code === null ? __('feedback::panel.overview.all_groups') : ($segments[$lastRun->subject_code] ?? null)?->label ?? $lastRun->subject_code,
                    'count' => $lastRun->meta['count'] ?? 0,
                ]) }}
            @endif
        </flux:text>
    </flux:card>

    <section class="space-y-3">
        <flux:heading size="lg" level="2">{{ __('feedback::panel.overview.waiting') }}</flux:heading>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            @foreach ([
                ['conversations', $overview['waiting']['conversations'], route('feedback.panel.conversations')],
                ['proposals', $overview['waiting']['proposals'], route('feedback.panel.approvals')],
                ['uncertain_sends', $overview['review']['uncertain_sends'], route('feedback.panel.conversations', ['filter' => 'review'])],
                ['held_messages', $overview['review']['held_messages'], route('feedback.panel.conversations', ['filter' => 'review'])],
                ['messages_without_conversation', $overview['review']['messages_without_conversation'], route('feedback.panel.conversations', ['filter' => 'review'])],
            ] as [$name, $count, $url])
                <a href="{{ $url }}" class="block rounded-xl border border-zinc-200 p-4 hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5">
                    <span class="block text-2xl font-semibold tabular-nums">{{ $count }}</span>
                    <span class="block text-sm text-zinc-500 dark:text-zinc-300">{{ trans_choice("feedback::panel.overview.counts.{$name}", $count) }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="space-y-3">
        <flux:heading size="lg" level="2">{{ __('feedback::panel.overview.quota') }}</flux:heading>
        <dl class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($overview['quota']['used'] as $name => $used)
                <div class="flex justify-between gap-4 px-4 py-2 text-sm">
                    <dt>{{ __("feedback::panel.overview.used.{$name}") }}</dt>
                    <dd class="tabular-nums whitespace-nowrap">{{ isset($overview['quota']['limits'][$name]) ? __('feedback::panel.overview.of', ['used' => $used, 'limit' => $overview['quota']['limits'][$name]]) : $used }}</dd>
                </div>
            @endforeach
        </dl>
        <flux:text>{{ __('feedback::panel.overview.quota_text', ['count' => $overview['automatic_room_today']]) }}</flux:text>
    </section>

    <section class="space-y-3">
        <flux:heading size="lg" level="2">{{ __('feedback::panel.overview.groups') }}</flux:heading>
        <flux:text>{{ __('feedback::panel.overview.measured_at', ['when' => \Carbon\CarbonImmutable::parse($report['measured_at'])->setTimezone($timezone)->isoFormat('LT')]) }}</flux:text>

        @foreach ($report['groups'] as $key => $group)
            <flux:card class="space-y-3">
                <div>
                    <flux:heading level="3">{{ ($segments[$key] ?? null)?->label ?? $key }}</flux:heading>
                    <flux:text>{{ ($segments[$key] ?? null)?->description ?? __('feedback::panel.overview.old_group') }}</flux:text>
                </div>
                <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-4">
                    @foreach (['eligible', 'report_only', 'contacted', 'delivered', 'bounced', 'replied', 'unsubscribed', 'returned'] as $name)
                        <div class="flex justify-between gap-2">
                            <dt class="text-zinc-500 dark:text-zinc-300">{{ __("feedback::panel.overview.report.{$name}") }}</dt>
                            <dd class="font-medium tabular-nums">{{ is_array($group[$name]) ? array_sum($group[$name]) : $group[$name] }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($group['report_only'] !== [] || $group['not_eligible'] !== [])
                    <details class="text-sm">
                        <summary class="cursor-pointer py-1">{{ __('feedback::panel.overview.reasons') }}</summary>
                        <ul class="mt-1 space-y-1">
                            @foreach (['report_only', 'not_eligible'] as $outcome)
                                @foreach ($group[$outcome] as $reason => $count)
                                    <li class="flex justify-between gap-4"><span>{{ __("feedback::panel.overview.report.{$outcome}") }}: {{ \Andremellow\Feedback\Support\PanelLabel::code($reason) }}</span><span class="tabular-nums">{{ $count }}</span></li>
                                @endforeach
                            @endforeach
                        </ul>
                    </details>
                @endif
                @foreach ($group['by'] as $attribute => $cuts)
                    <details class="text-sm">
                        <summary class="cursor-pointer py-1">{{ __('feedback::panel.overview.by', ['name' => \Andremellow\Feedback\Support\PanelLabel::code($attribute)]) }}</summary>
                        <div class="mt-1 overflow-x-auto">
                            <table class="w-full text-start">
                                <thead><tr><th></th><th class="px-2 text-end font-medium">{{ __('feedback::panel.yes') }}</th><th class="ps-2 text-end font-medium">{{ __('feedback::panel.no') }}</th></tr></thead>
                                <tbody>
                                    @foreach (['eligible', 'report_only', 'contacted', 'delivered', 'bounced', 'replied', 'unsubscribed', 'returned'] as $name)
                                        <tr>
                                            <th class="py-0.5 text-start font-normal">{{ __("feedback::panel.overview.report.{$name}") }}</th>
                                            @foreach (['yes', 'no'] as $side)
                                                <td class="px-2 text-end tabular-nums last:pe-0">{{ is_array($cuts[$side][$name]) ? array_sum($cuts[$side][$name]) : $cuts[$side][$name] }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            </flux:card>
        @endforeach
    </section>

    <section class="space-y-3">
        <flux:heading size="lg" level="2">{{ __('feedback::panel.overview.tokens') }}</flux:heading>
        @forelse ($tokens as $token)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 px-4 py-3 text-sm dark:border-white/10">
                <span>{{ $token->name }} · {{ __("feedback::panel.overview.scopes.{$token->scope->value}") }}</span>
                <flux:badge :color="$token->expires_at->lte($now) ? 'red' : ($token->expires_at->lt($now->addDays(7)) ? 'yellow' : 'green')">
                    {{ __($token->expires_at->lte($now) ? 'feedback::panel.overview.expired' : 'feedback::panel.overview.valid_until', ['when' => $token->expires_at->setTimezone($timezone)->isoFormat('lll')]) }}
                </flux:badge>
            </div>
        @empty
            <flux:text>{{ __('feedback::panel.overview.no_tokens') }}</flux:text>
        @endforelse
        @if ($tokens->hasPages())<flux:pagination :paginator="$tokens" />@endif
    </section>
</div>
