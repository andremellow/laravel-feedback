<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\ReplyDraftFactory;
use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\DraftStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[UseFactory(ReplyDraftFactory::class)]
class ReplyDraft extends Model
{
    /** @use HasFactory<ReplyDraftFactory> */
    use HasFactory;

    use HasUlids;

    protected $table = 'feedback_reply_drafts';

    protected $fillable = [
        'public_code',
        'conversation_id',
        'based_on_inbound_id',
        'body',
        'body_hash',
        'author_type',
        'author_ref',
        'status',
    ];

    protected $hidden = ['body'];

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

    /** @return HasOne<OutboundMessage, $this> */
    public function message(): HasOne
    {
        return $this->hasOne(OutboundMessage::class, 'draft_id');
    }

    /** @return HasMany<Approval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'draft_id');
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function proposed(Builder $query): void
    {
        $query->where('status', DraftStatus::Proposed);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', [DraftStatus::Proposed, DraftStatus::Approved]);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('status', DraftStatus::Approved);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function sent(Builder $query): void
    {
        $query->where('status', DraftStatus::Sent);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
            'author_type' => ActorType::class,
            'status' => DraftStatus::class,
        ];
    }
}
