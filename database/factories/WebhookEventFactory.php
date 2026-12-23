<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<WebhookEvent> */
class WebhookEventFactory extends Factory
{
    protected $model = WebhookEvent::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'provider_event_id' => 'msg_'.Str::random(20),
            'type' => 'email.received',
        ];
    }
}
