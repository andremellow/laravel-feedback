<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\WebhookEventFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(WebhookEventFactory::class)]
class WebhookEvent extends Model
{
    /** @use HasFactory<WebhookEventFactory> */
    use HasFactory;

    protected $table = 'feedback_webhook_events';

    protected $fillable = [
        'provider_event_id',
        'type',
        'processed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'processed_at' => 'immutable_datetime',
        ];
    }
}
