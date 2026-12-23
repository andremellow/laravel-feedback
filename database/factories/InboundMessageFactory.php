<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\InboundMessage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<InboundMessage> */
class InboundMessageFactory extends Factory
{
    protected $model = InboundMessage::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'provider_email_id' => (string) Str::uuid(),
            'raw_text' => 'It was fine.',
            'filtered_text' => 'It was fine.',
            'status' => InboundStatus::Released,
            'received_at' => now(),
        ];
    }
}
