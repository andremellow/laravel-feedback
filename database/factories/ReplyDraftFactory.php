<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\ReplyDraft;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReplyDraft> */
class ReplyDraftFactory extends Factory
{
    protected $model = ReplyDraft::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'body' => 'Thank you!',
            'body_hash' => hash('sha256', 'Thank you!'),
            'author_type' => ActorType::Token,
            'status' => DraftStatus::Proposed,
        ];
    }
}
