<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\ReplyDraft;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Approval> */
class ApprovalFactory extends Factory
{
    protected $model = Approval::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'draft_id' => ReplyDraft::factory(),
            'body_hash' => hash('sha256', 'Thank you!'),
            'approved_by' => '1',
            'approved_at' => now(),
            'expires_at' => now()->addMinutes(10),
        ];
    }
}
