<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Data\SendResult;
use Andremellow\Feedback\Enums\Channel;
use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Models\TemplateVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

final readonly class OutboundMessageService
{
    public static function subjectKey(string $subjectId): string
    {
        return 'auto:'.$subjectId;
    }

    public static function addressKey(string $addressHash): string
    {
        return 'auto:'.$addressHash;
    }

    public function find(int $id): ?OutboundMessage
    {
        return OutboundMessage::query()->with(['conversation.recipient', 'templateVersion', 'draft'])->find($id);
    }

    /**
     * Which of these accounts already had their one automatic message, sent or on its way.
     *
     * @param  list<string>  $subjectIds
     * @return array<string, true>
     */
    public function contacted(array $subjectIds): array
    {
        return OutboundMessage::query()
            ->whereIn('dedupe_key', array_map(self::subjectKey(...), $subjectIds))
            ->contacted()
            ->pluck('dedupe_key')
            ->mapWithKeys(fn (string $key): array => [substr($key, 5) => true])
            ->all();
    }

    public function automaticFor(string $subjectId): ?OutboundMessage
    {
        return OutboundMessage::query()->with('conversation')->where('dedupe_key', self::subjectKey($subjectId))->first();
    }

    /** Another account already used this address, even if that account is gone. */
    public function addressIsTaken(string $addressHash, string $subjectId): bool
    {
        return OutboundMessage::query()
            ->where('address_guard', self::addressKey($addressHash))
            ->where('dedupe_key', '!=', self::subjectKey($subjectId))
            ->exists();
    }

    public function waitingAutomatic(): int
    {
        return OutboundMessage::query()->automatic()->pending()->count();
    }

    /** Null when another account wrote to the same address at the same moment. */
    public function createAutomatic(Conversation $conversation, TemplateVersion $version, string $subjectId, string $addressHash, string $body): ?OutboundMessage
    {
        $message = OutboundMessage::query()->createOrFirst(['address_guard' => self::addressKey($addressHash)], [
            'conversation_id' => $conversation->id,
            'kind' => OutboundKind::Automatic,
            'channel' => Channel::Email,
            'dedupe_key' => self::subjectKey($subjectId),
            'status' => OutboundStatus::Pending,
            ...$this->automaticContent($version, $addressHash, $body),
        ]);

        return $message->wasRecentlyCreated ? $message : null;
    }

    /** Only a canceled message, which never reached the provider, may wait again. */
    public function reviveAutomatic(OutboundMessage $message, TemplateVersion $version, string $subjectId, string $addressHash, string $body): bool
    {
        $locked = OutboundMessage::query()->whereKey($message->id)->lockForUpdate()->first();

        if ($locked?->status !== OutboundStatus::Canceled || $this->addressIsTaken($addressHash, $subjectId)) {
            return false;
        }

        return $locked->update([
            'status' => OutboundStatus::Pending,
            'claimed_at' => null,
            'failure_code' => null,
            ...$this->automaticContent($version, $addressHash, $body),
        ]);
    }

    /** The subject of the first message, which the replies keep. */
    public function subjectOf(int $conversationId): ?string
    {
        return OutboundMessage::query()->where('conversation_id', $conversationId)->automatic()->oldest('id')->value('subject');
    }

    /** The message of an approved text. A canceled one waits again; any other state means it is not waiting for approval. */
    public function queueReply(Conversation $conversation, ReplyDraft $draft, string $subject): ?OutboundMessage
    {
        $content = [
            'status' => OutboundStatus::Pending,
            'subject' => $subject,
            'body' => $draft->body,
            'body_hash' => $draft->body_hash,
        ];

        $message = OutboundMessage::query()->createOrFirst(['dedupe_key' => 'reply:'.$draft->id], [
            'conversation_id' => $conversation->id,
            'kind' => OutboundKind::Reply,
            'channel' => Channel::Email,
            'draft_id' => $draft->id,
            ...$content,
        ]);

        if ($message->wasRecentlyCreated) {
            return $message;
        }

        $locked = OutboundMessage::query()->whereKey($message->id)->lockForUpdate()->firstOrFail();

        return $locked->status === OutboundStatus::Canceled && $locked->update([...$content, 'claimed_at' => null, 'failure_code' => null]) ? $locked : null;
    }

    /**
     * Takes back the message of a text that is being refused or changed. Answers false when it is
     * too late: it already left, is leaving or waits for a review.
     */
    public function withdrawReply(int $draftId, string $reason): bool
    {
        $message = OutboundMessage::query()->where('draft_id', $draftId)->lockForUpdate()->first();

        return match ($message?->status) {
            null, OutboundStatus::Canceled => true,
            OutboundStatus::Pending => $this->cancelPending($message->id, $reason),
            default => false,
        };
    }

    public function cancelWaitingReplies(int $conversationId, string $reason): void
    {
        OutboundMessage::query()
            ->where('conversation_id', $conversationId)
            ->where('kind', OutboundKind::Reply)
            ->pending()
            ->update(['status' => OutboundStatus::Canceled, 'failure_code' => $reason]);
    }

    public function findByCode(string $publicCode): ?OutboundMessage
    {
        return OutboundMessage::query()->where('public_code', strtolower($publicCode))->first();
    }

    /** Writes what a person decided. A refused reply can only be settled as not sent. */
    public function resolve(int $id, bool $left, CarbonImmutable $now): bool
    {
        $message = OutboundMessage::query()->whereKey($id)->undecided()->lockForUpdate()->first();

        if ($message === null || ($left && $message->status === OutboundStatus::Failed)) {
            return false;
        }

        return $message->update($left ? ['status' => OutboundStatus::Sent, 'sent_at' => $message->claimed_at ?? $now] : ['status' => OutboundStatus::Failed]);
    }

    public function countUncertain(): int
    {
        return OutboundMessage::query()->uncertain()->count();
    }

    /** @return LazyCollection<int, OutboundMessage> */
    public function sentAutomatic(): LazyCollection
    {
        return OutboundMessage::query()
            ->select(['id', 'conversation_id', 'created_at', 'sent_at', 'delivered_at', 'bounced_at'])
            ->with(['conversation:id,recipient_id,segment_key,last_inbound_id,report_attributes', 'conversation.recipient:id,subject_id,address_hash'])
            ->automatic()
            ->sent()
            ->lazyById(200);
    }

    public function claim(int $id, CarbonImmutable $now): bool
    {
        return OutboundMessage::query()
            ->whereKey($id)
            ->pending()
            ->update(['status' => OutboundStatus::Sending, 'claimed_at' => $now]) === 1;
    }

    public function cancelPending(int $id, string $reason): bool
    {
        return OutboundMessage::query()
            ->whereKey($id)
            ->pending()
            ->update(['status' => OutboundStatus::Canceled, 'failure_code' => $reason]) === 1;
    }

    /**
     * Records a result only while the message is being sent, so a late answer never undoes a review.
     *
     * @param  array<string, mixed>  $values
     */
    public function finish(int $id, OutboundStatus $status, array $values = []): bool
    {
        return OutboundMessage::query()
            ->whereKey($id)
            ->sending()
            ->update(['status' => $status, ...$values]) === 1;
    }

    /** @return Collection<int, int> */
    public function sendingSince(CarbonImmutable $limit): Collection
    {
        return OutboundMessage::query()->sending()->where('claimed_at', '<', $limit)->orderBy('id')->pluck('id');
    }

    /** @return Collection<int, OutboundMessage> */
    public function waitingSince(CarbonImmutable $limit): Collection
    {
        return OutboundMessage::query()->pending()->where('updated_at', '<', $limit)->orderBy('id')->limit(200)->get();
    }

    /** Marks a waiting message as queued again. Answers false when it left the queue meanwhile. */
    public function touchPending(int $id): bool
    {
        return OutboundMessage::query()->whereKey($id)->pending()->update(['updated_at' => now()]) === 1;
    }

    public function markDelivered(string $providerMessageId, CarbonImmutable $at): void
    {
        OutboundMessage::query()->fromProvider($providerMessageId)->whereNull('delivered_at')->update(['delivered_at' => $at]);
    }

    public function markBounced(string $providerMessageId, CarbonImmutable $at): void
    {
        OutboundMessage::query()->fromProvider($providerMessageId)->whereNull('bounced_at')->update(['bounced_at' => $at]);
    }

    public function isOurs(string $providerMessageId): bool
    {
        return OutboundMessage::query()->fromProvider($providerMessageId)->exists();
    }

    /** The provider refused our quota, our key or our domain, whatever our own counters say. */
    public function providerRefusedUs(CarbonImmutable $now): bool
    {
        return OutboundMessage::query()
            ->where(fn ($query) => $query->whereIn('failure_code', ['daily_quota_exceeded', SendResult::ACCESS_REFUSED])->where('updated_at', '>=', $now->utc()->startOfDay()))
            ->orWhere(fn ($query) => $query->where('failure_code', 'monthly_quota_exceeded')->where('updated_at', '>=', $now->utc()->startOfMonth()))
            ->exists();
    }

    public function purgeBefore(CarbonImmutable $limit): void
    {
        OutboundMessage::query()
            ->whereNotNull('body')
            ->whereNotIn('status', [OutboundStatus::Pending, OutboundStatus::Sending])
            ->where('updated_at', '<', $limit)
            ->update(['body' => null]);
    }

    /**
     * What waits is canceled. What is being sent keeps its state, so its result is still recorded.
     *
     * @param  list<int>  $conversationIds
     */
    public function erase(array $conversationIds): void
    {
        $messages = OutboundMessage::query()->whereIn('conversation_id', $conversationIds)->orderBy('id')->lockForUpdate()->get(['id', 'public_code', 'status']);

        foreach ($messages as $message) {
            $message->update([
                'body' => null,
                'dedupe_key' => 'forgotten:'.$message->public_code,
                ...($message->status === OutboundStatus::Pending ? ['status' => OutboundStatus::Canceled, 'failure_code' => 'account_gone'] : []),
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function automaticContent(TemplateVersion $version, string $addressHash, string $body): array
    {
        return [
            'template_version_id' => $version->id,
            'subject' => $version->subject,
            'body' => $body,
            'body_hash' => hash('sha256', $body),
            'address_guard' => self::addressKey($addressHash),
        ];
    }
}
