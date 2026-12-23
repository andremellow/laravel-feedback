<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\OutboundMessageFactory;
use Andremellow\Feedback\Enums\Channel;
use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Enums\OutboundStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseFactory(OutboundMessageFactory::class)]
class OutboundMessage extends Model
{
    /** @use HasFactory<OutboundMessageFactory> */
    use HasFactory;

    use HasUlids;

    protected $table = 'feedback_outbound_messages';

    protected $fillable = [
        'public_code',
        'conversation_id',
        'kind',
        'channel',
        'template_version_id',
        'draft_id',
        'subject',
        'body',
        'body_hash',
        'status',
        'dedupe_key',
        'address_guard',
        'provider_message_id',
        'claimed_at',
        'sent_at',
        'delivered_at',
        'bounced_at',
        'failure_code',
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

    /** @return BelongsTo<TemplateVersion, $this> */
    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class, 'template_version_id');
    }

    /** @return BelongsTo<ReplyDraft, $this> */
    public function draft(): BelongsTo
    {
        return $this->belongsTo(ReplyDraft::class, 'draft_id');
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function automatic(Builder $query): void
    {
        $query->where('kind', OutboundKind::Automatic);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', OutboundStatus::Pending);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function sending(Builder $query): void
    {
        $query->where('status', OutboundStatus::Sending);
    }

    /**
     * Waits for a person: nobody knows if it left, or the provider refused a reply somebody approved.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function undecided(Builder $query): void
    {
        $query->where(fn ($either) => $either
            ->uncertain()
            ->orWhere(fn ($refused) => $refused->refused()->whereHas('draft', fn ($draft) => $draft->approved())));
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function answering(Builder $query, int $inboundId): void
    {
        $query->sent()->whereHas('draft', fn ($draft) => $draft->where('based_on_inbound_id', $inboundId));
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function contacted(Builder $query): void
    {
        $query->where('status', '!=', OutboundStatus::Canceled);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function fromProvider(Builder $query, string $providerMessageId): void
    {
        $query->where('provider_message_id', $providerMessageId);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function sent(Builder $query): void
    {
        $query->where('status', OutboundStatus::Sent);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function uncertain(Builder $query): void
    {
        $query->where('status', OutboundStatus::NeedsReview);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function refused(Builder $query): void
    {
        $query->where('status', OutboundStatus::Failed);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => OutboundKind::class,
            'channel' => Channel::class,
            'status' => OutboundStatus::class,
            'body' => 'encrypted',
            'claimed_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'bounced_at' => 'immutable_datetime',
        ];
    }
}
