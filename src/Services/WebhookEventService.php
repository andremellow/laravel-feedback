<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Models\WebhookEvent;

final readonly class WebhookEventService
{
    /** Registers the notice and says if its work is already done. */
    public function wasProcessed(string $eventId, string $type): bool
    {
        WebhookEvent::query()->insertOrIgnore(['provider_event_id' => $eventId, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);

        return WebhookEvent::query()->where('provider_event_id', $eventId)->whereNotNull('processed_at')->exists();
    }

    public function markProcessed(string $eventId): void
    {
        WebhookEvent::query()->where('provider_event_id', $eventId)->update(['processed_at' => now()]);
    }
}
