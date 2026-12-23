<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Models\QuotaCounter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;

/** Daily and monthly counters, in UTC as Resend counts them. */
final readonly class QuotaService
{
    public const int MAX_AUTOMATIC = 25;

    public function __construct(private Config $config, private OutboundMessageService $messages) {}

    /**
     * Takes one place in every counter, or answers false at the first one that is full. The caller
     * rolls back its transaction on false. The order never changes, so two calls cannot deadlock.
     */
    public function reserve(OutboundKind $kind, CarbonImmutable $now): bool
    {
        foreach ($this->limits($kind) as [$counter, $monthly, $limit]) {
            if (! $this->increment($this->period($now, $monthly), $counter, 1, $limit)) {
                return false;
            }
        }

        return true;
    }

    /** Mail that already happened, sent by the app or received. It always counts. */
    public function record(int $messages, CarbonImmutable $now, bool $inbound = false): void
    {
        $this->increment($this->period($now, false), QuotaKind::Account, $messages);

        if ($inbound) {
            $this->increment($this->period($now, false), QuotaKind::Inbound, $messages);
        }

        $this->increment($this->period($now, true), QuotaKind::Account, $messages);
    }

    /** How many more automatic messages fit now. */
    public function automaticRoom(CarbonImmutable $now): int
    {
        $room = array_map(
            fn (array $limit): int => $limit[2] === null ? PHP_INT_MAX : $limit[2] - $this->used($this->period($now, $limit[1]), $limit[0]),
            $this->limits(OutboundKind::Automatic),
        );

        return max(0, min($room));
    }

    /** @return array{automatic: int, total: int, account_day: int, account_month: int, inbound_day: int} */
    public function usage(CarbonImmutable $now): array
    {
        $day = $this->period($now, false);

        return [
            'automatic' => $this->used($day, QuotaKind::Automatic),
            'total' => $this->used($day, QuotaKind::Total),
            'account_day' => $this->used($day, QuotaKind::Account),
            'account_month' => $this->used($this->period($now, true), QuotaKind::Account),
            'inbound_day' => $this->used($day, QuotaKind::Inbound),
        ];
    }

    /** Received mail or total use passed what was expected, so the reminders of the app may be at risk. */
    public function needsAttention(CarbonImmutable $now): bool
    {
        $usage = $this->usage($now);

        return $usage['inbound_day'] >= (int) $this->config->get('feedback.alerts.inbound_day')
            || $usage['account_day'] > (int) $this->config->get('feedback.alerts.account_day')
            || $usage['account_month'] > (int) $this->config->get('feedback.alerts.account_month')
            || $this->messages->providerRefusedUs($now);
    }

    /** @return array{automatic: int, total: int, account_day: ?int, account_month: ?int} Null means the plan has no such limit. */
    public function ceilings(): array
    {
        $limits = $this->limits(OutboundKind::Reply);

        return ['automatic' => $this->automaticCap(), 'total' => $limits[0][2], 'account_day' => $limits[1][2], 'account_month' => $limits[2][2]];
    }

    public function automaticCap(): int
    {
        return min(self::MAX_AUTOMATIC, max(0, (int) $this->config->get('feedback.caps.automatic')));
    }

    /** @return list<array{QuotaKind, bool, ?int}> Counter, monthly or daily, and its limit. */
    private function limits(OutboundKind $kind): array
    {
        $automatic = $kind === OutboundKind::Automatic;
        $daily = $this->config->get('feedback.quota.daily');
        $monthly = $this->config->get('feedback.quota.monthly');

        return [
            ...($automatic ? [[QuotaKind::Automatic, false, $this->automaticCap()]] : []),
            [QuotaKind::Total, false, (int) $this->config->get('feedback.caps.total')],
            [QuotaKind::Account, false, $daily === null ? null : (int) $daily - ($automatic ? (int) $this->config->get('feedback.quota.app_reserve') : 0)],
            [QuotaKind::Account, true, $monthly === null ? null : (int) $monthly - ($automatic ? (int) $this->config->get('feedback.quota.app_reserve_monthly') : 0)],
        ];
    }

    private function increment(string $period, QuotaKind $kind, int $by, ?int $limit = null): bool
    {
        QuotaCounter::query()->insertOrIgnore(['period' => $period, 'kind' => $kind, 'count' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return QuotaCounter::query()
            ->where('period', $period)
            ->where('kind', $kind)
            ->when($limit !== null, fn ($query) => $query->where('count', '<=', $limit - $by))
            ->increment('count', $by) === 1;
    }

    private function used(string $period, QuotaKind $kind): int
    {
        return (int) QuotaCounter::query()->where('period', $period)->where('kind', $kind)->value('count');
    }

    private function period(CarbonImmutable $now, bool $monthly): string
    {
        return $now->utc()->format($monthly ? 'Y-m' : 'Y-m-d');
    }
}
