<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Models\Suppression;

final readonly class SuppressionService
{
    public function reasonFor(string $addressHash): ?SuppressionReason
    {
        return Suppression::query()->where('address_hash', $addressHash)->first()?->reason;
    }

    /**
     * @param  list<string>  $addressHashes
     * @return array<string, true>
     */
    public function unsubscribedAmong(array $addressHashes): array
    {
        return array_fill_keys(
            Suppression::query()->whereIn('address_hash', $addressHashes)->where('reason', SuppressionReason::Unsubscribed)->pluck('address_hash')->all(),
            true,
        );
    }

    /** Answers true when the address was free. A bounce, a complaint or a manual block replaces an unsubscribe. */
    public function block(string $addressHash, SuppressionReason $reason): bool
    {
        $new = Suppression::query()->insertOrIgnore(['address_hash' => $addressHash, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]) > 0;

        if ($reason !== SuppressionReason::Unsubscribed) {
            Suppression::query()
                ->where('address_hash', $addressHash)
                ->where('reason', SuppressionReason::Unsubscribed)
                ->update(['reason' => $reason]);
        }

        return $new;
    }
}
