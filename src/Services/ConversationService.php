<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\ConversationFilter;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\Recipient;
use Illuminate\Contracts\Pagination\Paginator;

final readonly class ConversationService
{
    private const int PER_PAGE = 20;

    /** Messages of each side shown in the panel. */
    private const int HISTORY = 100;

    /** @param  array<string, bool>  $attributes */
    public function open(Recipient $recipient, string $segmentKey, array $attributes): Conversation
    {
        return $recipient->conversations()->create([
            'segment_key' => $segmentKey,
            'reply_token' => bin2hex(random_bytes(16)),
            'status' => ConversationStatus::AwaitingThem,
            'report_attributes' => $attributes,
        ]);
    }

    /** @param  array<string, bool>  $attributes */
    public function moveToSegment(Conversation $conversation, string $segmentKey, array $attributes): void
    {
        $conversation->update(['segment_key' => $segmentKey, 'report_attributes' => $attributes, 'status' => ConversationStatus::AwaitingThem]);
    }

    public function lock(int $id): Conversation
    {
        return Conversation::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function lockByCode(string $publicCode): ?Conversation
    {
        return Conversation::query()->where('public_code', strtolower($publicCode))->lockForUpdate()->first();
    }

    /** @return Paginator<int, Conversation> The longest wait first. */
    public function awaitingReply(int $page): Paginator
    {
        return Conversation::query()
            ->awaitingReply()
            ->with(['lastInbound:id,received_at', 'openDraft'])
            ->withCount(['inboundMessages as readable_count' => fn ($query) => $query->readable()])
            ->withMin(['inboundMessages as waiting_since_id' => fn ($query) => $query->unanswered()], 'id')
            ->orderBy('waiting_since_id')
            ->orderBy('id')
            ->simplePaginate(perPage: 20, page: $page);
    }

    public function countAwaitingReply(): int
    {
        return Conversation::query()->awaitingReply()->count();
    }

    /** Null for a conversation that is closed, forgotten or has nothing an assistant may read. */
    public function readableByAssistant(string $publicCode, int $messages): ?Conversation
    {
        return Conversation::query()
            ->where('public_code', strtolower($publicCode))
            ->open()
            ->whereHas('recipient', fn ($query) => $query->withAccount())
            ->whereHas('inboundMessages', fn ($query) => $query->readable())
            ->with([
                'recipient',
                'inboundMessages' => fn ($query) => $query->readable()->latest('id')->limit($messages),
                'outboundMessages' => fn ($query) => $query->sent()->with(['templateVersion', 'draft'])->latest('id')->limit($messages),
            ])
            ->withCount(['inboundMessages as held_count' => fn ($query) => $query->held()])
            ->first();
    }

    /** Removes a conversation that was opened in this same transaction and never got a message. */
    public function discard(Conversation $conversation): void
    {
        $conversation->delete();
    }

    /** Waits for the person again, unless they wrote something newer meanwhile. */
    public function answered(int $id, ?int $answeredInboundId): void
    {
        Conversation::query()
            ->whereKey($id)
            ->open()
            ->where('last_inbound_id', $answeredInboundId)
            ->update(['status' => ConversationStatus::AwaitingThem]);
    }

    /** Asks a person to look at it. A closed conversation stays closed. */
    public function flag(int $id): void
    {
        Conversation::query()->whereKey($id)->open()->update(['status' => ConversationStatus::NeedsAttention]);
    }

    public function findByReplyToken(string $token): ?Conversation
    {
        return Conversation::query()->with('recipient')->where('reply_token', $token)->first();
    }

    /**
     * The newest message says what the conversation waits for. The text of an older one can arrive
     * late: it joins the history, and never reopens or asks again what was already settled.
     */
    public function received(Conversation $conversation, int $inboundId, ConversationStatus $status): void
    {
        if ($conversation->last_inbound_id !== null && $inboundId < $conversation->last_inbound_id) {
            $this->refreshStatus($conversation);

            return;
        }

        $conversation->update(['last_inbound_id' => $inboundId, 'status' => $status]);
    }

    public function close(Conversation $conversation): void
    {
        $conversation->update(['status' => ConversationStatus::Closed]);
    }

    /** The conversation goes back to the message before this one, as if it had not arrived. */
    public function forgetInbound(Conversation $conversation, int $inboundId): void
    {
        if ($conversation->last_inbound_id === $inboundId) {
            $conversation->update(['last_inbound_id' => $conversation->inboundMessages()->whereKeyNot($inboundId)->counted()->max('id')]);
        }
    }

    /** What the conversation waits for, after a person settled something in it. A closed one stays closed. */
    public function refreshStatus(Conversation $conversation): void
    {
        if ($conversation->status === ConversationStatus::Closed) {
            return;
        }

        $last = $conversation->inboundMessages()->released()->max('id');

        $conversation->update(['status' => match (true) {
            $conversation->inboundMessages()->held()->exists(), $conversation->outboundMessages()->undecided()->exists() => ConversationStatus::NeedsAttention,
            $last === null, $conversation->outboundMessages()->answering((int) $last)->exists() => ConversationStatus::AwaitingThem,
            default => ConversationStatus::AwaitingUs,
        }]);
    }

    public function findByCode(string $publicCode): ?Conversation
    {
        return Conversation::query()->with('recipient')->where('public_code', strtolower($publicCode))->first();
    }

    /** Everything an administrator may read about one conversation. */
    public function forPanel(string $publicCode): ?Conversation
    {
        return Conversation::query()
            ->where('public_code', strtolower($publicCode))
            ->with([
                'recipient',
                'openDraft.message',
                'latestDraft.message',
                'inboundMessages' => fn ($query) => $query->latest('id')->limit(self::HISTORY),
                'outboundMessages' => fn ($query) => $query->with('draft')->latest('id')->limit(self::HISTORY),
            ])
            ->first();
    }

    /** @return Paginator<int, Conversation> The page number comes from the request. */
    public function listFor(ConversationFilter $filter): Paginator
    {
        return Conversation::query()
            ->with('lastInbound:id,received_at')
            ->withExists('openDraft')
            ->withExists(['inboundMessages as has_held' => fn ($query) => $query->held()])
            ->withExists(['outboundMessages as has_undecided' => fn ($query) => $query->undecided()])
            ->tap(fn ($query) => match ($filter) {
                ConversationFilter::Waiting => $query->awaitingReply()->withMin(['inboundMessages as waiting_since_id' => fn ($messages) => $messages->unanswered()], 'id')->orderBy('waiting_since_id'),
                ConversationFilter::Review => $query->needsReview()->orderByDesc('updated_at'),
                ConversationFilter::Answered => $query->whereNotNull('last_inbound_id')->orderByDesc('last_inbound_id'),
                ConversationFilter::All => $query->started()->orderByDesc('updated_at'),
            })
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE);
    }

    /** @return list<int> */
    public function lockAndCloseAll(Recipient $recipient): array
    {
        $ids = $recipient->conversations()->orderBy('id')->lockForUpdate()->pluck('id')->all();
        Conversation::query()->whereIn('id', $ids)->update(['status' => ConversationStatus::Closed]);

        return $ids;
    }
}
