<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\AuditEventFactory;
use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(AuditEventFactory::class)]
class AuditEvent extends Model
{
    /** @use HasFactory<AuditEventFactory> */
    use HasFactory;

    protected $table = 'feedback_audit_events';

    protected $fillable = [
        'actor_type',
        'actor_ref',
        'action',
        'subject_code',
        'meta',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'action' => AuditAction::class,
            'meta' => 'array',
        ];
    }
}
