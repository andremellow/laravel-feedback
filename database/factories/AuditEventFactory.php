<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Models\AuditEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AuditEvent> */
class AuditEventFactory extends Factory
{
    protected $model = AuditEvent::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'actor_type' => ActorType::System,
            'action' => AuditAction::ToolCalled,
        ];
    }
}
