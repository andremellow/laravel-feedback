<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\InboundMessageFactory;
use Andremellow\Feedback\Enums\HoldReason;
use Andremellow\Feedback\Enums\InboundStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseFactory(InboundMessageFactory::class)]
class InboundMessage extends Model
{
    /** @use HasFactory<InboundMessageFactory> */
    use HasFactory;

    use HasUlids;

    protected $table = 'feedback_inbound_messages';

    protected $fillable = [
        'public_code',
        'conversation_id',
        'provider_email_id',
        'from_hash',
        'raw_text',
        'filtered_text',
        'attachment_count',
        'status',
        'hold_reason',
        'received_at',
    ];

    protected $hidden = ['raw_text', 'filtered_text'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_code'];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function awaitingContent(Builder $query): void
    {
        $query->where('status', InboundStatus::Received);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function released(Builder $query): void
    {
        $query->where('status', InboundStatus::Released);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function held(Builder $query): void
    {
        $query->where('status', InboundStatus::Held);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function unmatched(Builder $query): void
    {
        $query->where('status', InboundStatus::Unmatched);
    }

    /**
     * Nothing we sent answers it or anything the person wrote after it.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function unanswered(Builder $query): void
    {
        $query->counted()->whereNotExists(ReplyDraft::query()
            ->sent()
            ->whereColumn('feedback_reply_drafts.conversation_id', 'feedback_inbound_messages.conversation_id')
            ->whereColumn('feedback_reply_drafts.based_on_inbound_id', '>=', 'feedback_inbound_messages.id'));
    }

    /**
     * The package gave up reading its content.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function lost(Builder $query): void
    {
        $query->held()->where('hold_reason', HoldReason::ContentUnavailable);
    }

    /**
     * Messages that count as something the person said, even when their text is already gone. One
     * that an administrator discarded keeps the reason why it was held.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function counted(Builder $query): void
    {
        $query->where(fn ($either) => $either
            ->whereIn('status', [InboundStatus::Released, InboundStatus::Held])
            ->orWhere(fn ($purged) => $purged->where('status', InboundStatus::Purged)->whereNull('hold_reason')));
    }

    /**
     * Without a conversation to show them in: unknown address, content lost or never fetched.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function loose(Builder $query, CarbonImmutable $lateSince): void
    {
        $query->whereNull('conversation_id')->where(fn ($either) => $either
            ->whereIn('status', [InboundStatus::Unmatched, InboundStatus::Held])
            ->orWhere(fn ($late) => $late->awaitingContent()->where('received_at', '<', $lateSince)));
    }

    /**
     * What an assistant may see: released and still with its filtered text.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function readable(Builder $query): void
    {
        $query->released()->whereNotNull('filtered_text');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'raw_text' => 'encrypted',
            'filtered_text' => 'encrypted',
            'attachment_count' => 'integer',
            'status' => InboundStatus::class,
            'hold_reason' => HoldReason::class,
            'received_at' => 'immutable_datetime',
        ];
    }
}
