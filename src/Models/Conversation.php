<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\ConversationFactory;
use Andremellow\Feedback\Enums\ConversationStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[UseFactory(ConversationFactory::class)]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    use HasUlids;

    protected $table = 'feedback_conversations';

    protected $fillable = [
        'public_code',
        'recipient_id',
        'segment_key',
        'reply_token',
        'status',
        'last_inbound_id',
        'report_attributes',
    ];

    protected $hidden = ['reply_token'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_code'];
    }

    /** @return BelongsTo<Recipient, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class, 'recipient_id');
    }

    /** @return HasMany<InboundMessage, $this> */
    public function inboundMessages(): HasMany
    {
        return $this->hasMany(InboundMessage::class, 'conversation_id');
    }

    /** @return HasMany<OutboundMessage, $this> */
    public function outboundMessages(): HasMany
    {
        return $this->hasMany(OutboundMessage::class, 'conversation_id');
    }

    /** @return BelongsTo<InboundMessage, $this> */
    public function lastInbound(): BelongsTo
    {
        return $this->belongsTo(InboundMessage::class, 'last_inbound_id');
    }

    /** @return HasOne<ReplyDraft, $this> */
    public function openDraft(): HasOne
    {
        return $this->hasOne(ReplyDraft::class, 'conversation_id')->ofMany(['id' => 'max'], fn ($query) => $query->open());
    }

    /** @return HasOne<ReplyDraft, $this> */
    public function latestDraft(): HasOne
    {
        return $this->hasOne(ReplyDraft::class, 'conversation_id')->latestOfMany();
    }

    /** @return HasMany<ReplyDraft, $this> */
    public function drafts(): HasMany
    {
        return $this->hasMany(ReplyDraft::class, 'conversation_id');
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', '!=', ConversationStatus::Closed);
    }

    /**
     * The person wrote last and still has an account.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function awaitingReply(Builder $query): void
    {
        $query->where('status', ConversationStatus::AwaitingUs)->whereHas('recipient', fn ($recipient) => $recipient->withAccount());
    }

    /**
     * Something in it needs a person: a held message, an uncertain send or a refused one.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function needsReview(Builder $query): void
    {
        $query->where(fn ($either) => $either
            ->where('status', ConversationStatus::NeedsAttention)
            ->orWhereHas('inboundMessages', fn ($messages) => $messages->held())
            ->orWhereHas('outboundMessages', fn ($messages) => $messages->undecided()));
    }

    /**
     * Leaves out the ones whose only message was canceled before it left.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function started(Builder $query): void
    {
        $query->where(fn ($either) => $either
            ->whereNotNull('last_inbound_id')
            ->orWhereHas('outboundMessages', fn ($messages) => $messages->contacted()));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'report_attributes' => 'array',
        ];
    }
}
