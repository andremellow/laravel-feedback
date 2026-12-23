<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\Channel;
use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\OutboundMessage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<OutboundMessage> */
class OutboundMessageFactory extends Factory
{
    protected $model = OutboundMessage::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'kind' => OutboundKind::Automatic,
            'channel' => Channel::Email,
            'subject' => 'How was it?',
            'body' => 'Hi!',
            'body_hash' => hash('sha256', 'Hi!'),
            'status' => OutboundStatus::Pending,
            'dedupe_key' => 'auto:'.Str::random(12),
        ];
    }
}
