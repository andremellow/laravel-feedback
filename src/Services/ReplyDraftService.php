<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\ReplyDraft;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;

final readonly class ReplyDraftService
{
    /** Between two messages of the person. */
    private const int PROPOSALS = 3;

    public function lock(int $id): ReplyDraft
    {
        return ReplyDraft::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function findByCode(string $publicCode): ?ReplyDraft
    {
        return ReplyDraft::query()->where('public_code', $publicCode)->first();
    }

    /** The draft waiting for approval or already approved, if there is one. */
    public function openOf(int $conversationId): ?ReplyDraft
    {
        return ReplyDraft::query()->where('conversation_id', $conversationId)->open()->latest('id')->first();
    }

    public function proposalsLeft(int $inboundId): int
    {
        return max(0, self::PROPOSALS - ReplyDraft::query()->where('based_on_inbound_id', $inboundId)->where('author_type', ActorType::Token)->count());
    }

    /** Only one text waits in each conversation. */
    public function propose(Conversation $conversation, string $body, ActorType $author, ?string $reference): ReplyDraft
    {
        $conversation->drafts()->proposed()->update(['status' => DraftStatus::Superseded]);

        return $conversation->drafts()->create([
            'based_on_inbound_id' => $conversation->last_inbound_id,
            'body' => $body,
            'body_hash' => hash('sha256', $body),
            'author_type' => $author,
            'author_ref' => $reference,
            'status' => DraftStatus::Proposed,
        ]);
    }

    public function approve(ReplyDraft $draft, string $approvedBy, CarbonImmutable $now, int $minutes): void
    {
        $draft->approvals()->create([
            'body_hash' => $draft->body_hash,
            'approved_by' => $approvedBy,
            'approved_at' => $now,
            'expires_at' => $now->addMinutes($minutes),
        ]);
        $draft->update(['status' => DraftStatus::Approved]);
    }

    public function countProposed(): int
    {
        return ReplyDraft::query()->proposed()->count();
    }

    /** The text goes back to the approval queue, unless the person wrote again and it answers nothing any more. */
    public function reopen(int $id, ?int $lastInboundId): void
    {
        $draft = $this->lock($id);

        if ($draft->status === DraftStatus::Approved) {
            $draft->update(['status' => $draft->based_on_inbound_id === $lastInboundId ? DraftStatus::Proposed : DraftStatus::Stale]);
        }
    }

    public function hasUsableApproval(int $draftId, CarbonImmutable $now): bool
    {
        return Approval::query()->where('draft_id', $draftId)->usable($now)->exists();
    }

    /** Uses up the latest approval of this exact text. One approval lets one message out. */
    public function consumeApproval(int $draftId, string $bodyHash, CarbonImmutable $now): bool
    {
        $id = Approval::query()->where('draft_id', $draftId)->latest('id')->value('id');

        return Approval::query()
            ->whereKey($id)
            ->where('body_hash', $bodyHash)
            ->usable($now)
            ->update(['consumed_at' => $now]) === 1;
    }

    public function setStatus(int $id, DraftStatus $from, DraftStatus $to): bool
    {
        return ReplyDraft::query()->whereKey($id)->where('status', $from)->update(['status' => $to]) === 1;
    }

    public function rejectOpen(int $conversationId): void
    {
        ReplyDraft::query()->where('conversation_id', $conversationId)->open()->update(['status' => DraftStatus::Rejected]);
    }

    /** @return Paginator<int, ReplyDraft> The oldest first. The page number comes from the request. */
    public function waitingApproval(): Paginator
    {
        return ReplyDraft::query()->proposed()->with('conversation.lastInbound')->orderBy('id')->simplePaginate(10);
    }

    /**
     * Another message of the person arrived. An approved text that still waits in the queue does not
     * leave any more. One that is at the provider right now is settled by the answer of the provider.
     */
    public function markStale(int $conversationId): void
    {
        ReplyDraft::query()
            ->where('conversation_id', $conversationId)
            ->where(fn ($either) => $either
                ->proposed()
                ->orWhere(fn ($approved) => $approved->approved()->whereHas('message', fn ($message) => $message->where(fn ($still) => $still->pending()->orWhere->uncertain()->orWhere->refused()))))
            ->update(['status' => DraftStatus::Stale]);
    }

    /** Answers true when the person wrote again while this approved text was being sent. */
    public function markOutdated(int $id, ?int $lastInboundId): bool
    {
        return ReplyDraft::query()
            ->whereKey($id)
            ->approved()
            ->where('based_on_inbound_id', '!=', $lastInboundId)
            ->update(['status' => DraftStatus::Stale]) === 1;
    }

    public function purgeBefore(CarbonImmutable $limit): void
    {
        ReplyDraft::query()->whereNotNull('body')->where('created_at', '<', $limit)->update(['body' => null]);
        ReplyDraft::query()->whereNull('body')->open()->update(['status' => DraftStatus::Stale]);
    }

    /** @param  list<int>  $conversationIds */
    public function erase(array $conversationIds): void
    {
        ReplyDraft::query()->whereIn('conversation_id', $conversationIds)->update(['body' => null]);
        ReplyDraft::query()->whereIn('conversation_id', $conversationIds)->open()->update(['status' => DraftStatus::Stale]);
    }
}
