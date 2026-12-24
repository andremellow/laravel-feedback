<div class="feedback-panel">
    @include('feedback::panel.header')

    @if ($overview['quota_alert'])
        <div class="feedback-notice feedback-danger" role="alert">
            <strong>{{ __('feedback::panel.overview.quota_alert') }}</strong>
            <p>{{ __('feedback::panel.overview.quota_alert_text') }}</p>
        </div>
    @endif

    <section class="feedback-card">
        <div class="feedback-row">
            <h2>
                {{ __('feedback::panel.sending.title') }}
                <span class="feedback-badge {{ $overview['sending_enabled'] ? 'feedback-ok' : '' }}">{{ __($overview['sending_enabled'] ? 'feedback::panel.sending.on' : 'feedback::panel.sending.off') }}</span>
            </h2>
            @if ($overview['sending_enabled'])
                <button type="button" class="feedback-danger" wire:click="turnOff">{{ __('feedback::panel.sending.turn_off') }}</button>
            @else
                <button type="button" class="feedback-primary" wire:click="turnOn" @disabled($this->odkeyApproval) wire:confirm="{{ __('feedback::panel.sending.turn_on_confirm') }}">{{ __('feedback::panel.sending.turn_on') }}</button>
            @endif
        </div>
        <p>{{ __($overview['sending_enabled'] ? 'feedback::panel.sending.on_text' : 'feedback::panel.sending.off_text') }}</p>
        @include('feedback::panel.error', ['name' => 'sending'])
        @include('feedback::panel.odkey')

        @if ($missing !== [])
            <p>{{ __('feedback::panel.sending.missing', ['keys' => implode(', ', $missing)]) }}</p>
        @endif
        @unless ($receives)
            <p>{{ __('feedback::panel.sending.cannot_receive') }}</p>
        @endunless

        <p class="feedback-muted">
            @if ($lastRun === null)
                {{ __('feedback::panel.overview.never_ran') }}
            @else
                {{ __(($lastRun->meta['mode'] ?? null) === 'live' ? 'feedback::panel.overview.last_live' : 'feedback::panel.overview.last_simulated', [
                    'when' => $lastRun->created_at->setTimezone($timezone)->isoFormat('lll'),
                    'group' => $lastRun->subject_code === null ? __('feedback::panel.overview.all_groups') : ($segments[$lastRun->subject_code] ?? null)?->label ?? $lastRun->subject_code,
                    'count' => $lastRun->meta['count'] ?? 0,
                ]) }}
            @endif
        </p>
    </section>

    <section>
        <h2>{{ __('feedback::panel.overview.waiting') }}</h2>
        <div class="feedback-metrics">
            @foreach ([
                ['conversations', $overview['waiting']['conversations'], route('feedback.panel.conversations')],
                ['proposals', $overview['waiting']['proposals'], route('feedback.panel.approvals')],
                ['uncertain_sends', $overview['review']['uncertain_sends'], route('feedback.panel.conversations', ['filter' => 'review'])],
                ['held_messages', $overview['review']['held_messages'], route('feedback.panel.conversations', ['filter' => 'review'])],
                ['messages_without_conversation', $overview['review']['messages_without_conversation'], route('feedback.panel.conversations', ['filter' => 'review'])],
            ] as [$name, $count, $url])
                <a href="{{ $url }}" class="feedback-metric">
                    <strong>{{ $count }}</strong>
                    <span class="feedback-muted">{{ trans_choice("feedback::panel.overview.counts.{$name}", $count) }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section>
        <h2>{{ __('feedback::panel.overview.quota') }}</h2>
        <dl class="feedback-dl feedback-card">
            @foreach ($overview['quota']['used'] as $name => $used)
                <div>
                    <dt>{{ __("feedback::panel.overview.used.{$name}") }}</dt>
                    <dd>{{ isset($overview['quota']['limits'][$name]) ? __('feedback::panel.overview.of', ['used' => $used, 'limit' => $overview['quota']['limits'][$name]]) : $used }}</dd>
                </div>
            @endforeach
        </dl>
        <p class="feedback-muted">{{ __('feedback::panel.overview.quota_text', ['count' => $overview['automatic_room_today']]) }}</p>
    </section>

    <section>
        <h2>{{ __('feedback::panel.overview.groups') }}</h2>
        <p class="feedback-muted">{{ __('feedback::panel.overview.measured_at', ['when' => \Carbon\CarbonImmutable::parse($report['measured_at'])->setTimezone($timezone)->isoFormat('LT')]) }}</p>

        @foreach ($report['groups'] as $key => $group)
            <article class="feedback-card">
                <div>
                    <h3>{{ ($segments[$key] ?? null)?->label ?? $key }}</h3>
                    <p class="feedback-muted">{{ ($segments[$key] ?? null)?->description ?? __('feedback::panel.overview.old_group') }}</p>
                </div>
                <dl class="feedback-dl">
                    @foreach (['eligible', 'report_only', 'contacted', 'delivered', 'bounced', 'replied', 'unsubscribed', 'returned'] as $name)
                        <div>
                            <dt class="feedback-muted">{{ __("feedback::panel.overview.report.{$name}") }}</dt>
                            <dd>{{ is_array($group[$name]) ? array_sum($group[$name]) : $group[$name] }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($group['report_only'] !== [] || $group['not_eligible'] !== [])
                    <details>
                        <summary>{{ __('feedback::panel.overview.reasons') }}</summary>
                        <ul>
                            @foreach (['report_only', 'not_eligible'] as $outcome)
                                @foreach ($group[$outcome] as $reason => $count)
                                    <li class="feedback-row"><span>{{ __("feedback::panel.overview.report.{$outcome}") }}: {{ \Andremellow\Feedback\Support\PanelLabel::code($reason) }}</span><span>{{ $count }}</span></li>
                                @endforeach
                            @endforeach
                        </ul>
                    </details>
                @endif
                @foreach ($group['by'] as $attribute => $cuts)
                    <details>
                        <summary>{{ __('feedback::panel.overview.by', ['name' => \Andremellow\Feedback\Support\PanelLabel::code($attribute)]) }}</summary>
                        <div>
                            <table class="feedback-table">
                                <thead><tr><th></th><th>{{ __('feedback::panel.yes') }}</th><th>{{ __('feedback::panel.no') }}</th></tr></thead>
                                <tbody>
                                    @foreach (['eligible', 'report_only', 'contacted', 'delivered', 'bounced', 'replied', 'unsubscribed', 'returned'] as $name)
                                        <tr>
                                            <th>{{ __("feedback::panel.overview.report.{$name}") }}</th>
                                            @foreach (['yes', 'no'] as $side)
                                                <td>{{ is_array($cuts[$side][$name]) ? array_sum($cuts[$side][$name]) : $cuts[$side][$name] }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            </article>
        @endforeach
    </section>

    <section>
        <h2>{{ __('feedback::panel.overview.tokens') }}</h2>
        @forelse ($tokens as $token)
            <div class="feedback-card feedback-row">
                <span>{{ $token->name }} · {{ __("feedback::panel.overview.scopes.{$token->scope->value}") }}</span>
                <span class="feedback-badge {{ $token->expires_at->lte($now) ? 'feedback-danger' : ($token->expires_at->lt($now->addDays(7)) ? 'feedback-warn' : 'feedback-ok') }}">
                    {{ __($token->expires_at->lte($now) ? 'feedback::panel.overview.expired' : 'feedback::panel.overview.valid_until', ['when' => $token->expires_at->setTimezone($timezone)->isoFormat('lll')]) }}
                </span>
            </div>
        @empty
            <p class="feedback-muted">{{ __('feedback::panel.overview.no_tokens') }}</p>
        @endforelse
        @include('feedback::panel.pagination', ['paginator' => $tokens])
    </section>
</div>
