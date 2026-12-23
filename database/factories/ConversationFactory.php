<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\Recipient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'recipient_id' => Recipient::factory(),
            'segment_key' => 'signed_up',
            'reply_token' => bin2hex(random_bytes(16)),
            'status' => ConversationStatus::AwaitingThem,
            'report_attributes' => [],
        ];
    }
}
