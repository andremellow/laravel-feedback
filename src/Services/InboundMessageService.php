<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Models\InboundMessage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final readonly class InboundMessageService
{
    private const int PER_PAGE = 20;

    private const array ERASED = ['raw_text' => null, 'filtered_text' => null, 'from_hash' => null, 'status' => InboundStatus::Purged];

    /** Answers true only for the first notice of a message. */
    public function register(string $providerEmailId, CarbonImmutable $receivedAt): bool
    {
        return InboundMessage::query()->insertOrIgnore([
            'public_code' => (string) Str::ulid(),
            'provider_email_id' => $providerEmailId,
            'status' => InboundStatus::Received,
            'received_at' => $receivedAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function find(int $id): ?InboundMessage
    {
        return InboundMessage::query()->find($id);
    }

    /** The id of a message whose content was not fetched yet. */
    public function waitingFor(string $providerEmailId): ?int
    {
        return InboundMessage::query()->where('provider_email_id', $providerEmailId)->awaitingContent()->value('id');
    }

    /** @return Collection<int, int> Messages whose content is still missing. */
    public function waitingSince(CarbonImmutable $limit): Collection
    {
        return InboundMessage::query()->awaitingContent()->where('created_at', '<', $limit)->orderByDesc('id')->limit(200)->pluck('id');
    }

    /**
     * Writes the content once. Answers false when another worker already did.
     *
     * @param  array<string, mixed>  $values
     */
    public function settle(InboundMessage $message, InboundStatus $status, array $values = []): bool
    {
        $locked = InboundMessage::query()->whereKey($message->id)->awaitingContent()->lockForUpdate()->first();

        return $locked?->update(['status' => $status, ...$values]) === true;
    }

    /** @return int How many messages lost their full text. */
    public function purgeRawBefore(CarbonImmutable $limit): int
    {
        return InboundMessage::query()->whereNotNull('raw_text')->where('received_at', '<', $limit)->update(['raw_text' => null]);
    }

    public function purgeFilteredBefore(CarbonImmutable $limit): int
    {
        return InboundMessage::query()->whereNotNull('filtered_text')->where('received_at', '<', $limit)->update(['filtered_text' => null]);
    }

    /** Nothing readable is left in these. A message still without content after all this time will never have it. */
    public function markEmptyAsPurged(CarbonImmutable $limit): void
    {
        InboundMessage::query()
            ->whereNull('raw_text')
            ->whereNull('filtered_text')
            ->where('received_at', '<', $limit)
            ->where('status', '!=', InboundStatus::Purged)
            ->update(['status' => InboundStatus::Purged]);
    }

    /** @param  list<int>  $conversationIds */
    public function erase(array $conversationIds): void
    {
        InboundMessage::query()->whereIn('conversation_id', $conversationIds)->update(self::ERASED);
    }

    /**
     * Messages of these addresses that never found a conversation.
     *
     * @param  list<string>  $addressHashes
     */
    public function eraseUnmatched(array $addressHashes): void
    {
        InboundMessage::query()->whereNull('conversation_id')->whereIn('from_hash', $addressHashes)->update(self::ERASED);
    }

    /**
     * Fingerprints of the addresses the person surely used. A held message may come from somebody else.
     *
     * @param  list<int>  $conversationIds
     * @return list<string>
     */
    public function sendersOf(array $conversationIds): array
    {
        return InboundMessage::query()
            ->whereIn('conversation_id', $conversationIds)
            ->released()
            ->whereNotNull('from_hash')
            ->distinct()
            ->pluck('from_hash')
            ->all();
    }

    /** @return array{held_messages: int, messages_without_conversation: int} */
    public function countForReview(): array
    {
        return [
            'held_messages' => InboundMessage::query()->held()->count(),
            'messages_without_conversation' => InboundMessage::query()->unmatched()->count(),
        ];
    }

    public function findByCode(string $publicCode): ?InboundMessage
    {
        return InboundMessage::query()->where('public_code', strtolower($publicCode))->first();
    }

    /** Only a held message with a text the assistant can read. */
    public function release(int $id): bool
    {
        return InboundMessage::query()
            ->whereKey($id)
            ->held()
            ->whereNotNull('filtered_text')
            ->update(['status' => InboundStatus::Released, 'hold_reason' => null]) === 1;
    }

    /** Only a message that waits for review: what the person said and was accepted is not erased here. */
    public function discard(int $id): bool
    {
        return InboundMessage::query()
            ->whereKey($id)
            ->whereIn('status', [InboundStatus::Held, InboundStatus::Unmatched])
            ->update(self::ERASED) === 1;
    }

    /** @return Paginator<int, InboundMessage> Without a conversation, the newest first. It shares the screen with another list. */
    public function loose(CarbonImmutable $now): Paginator
    {
        return InboundMessage::query()->loose($now->subDay())->latest('id')->simplePaginate(self::PER_PAGE, pageName: 'loose');
    }

    public function hasLost(): bool
    {
        return InboundMessage::query()->lost()->exists();
    }

    /** @return Collection<int, int> Messages the package gave up fetching, now waiting for their content again. */
    public function waitAgain(): Collection
    {
        $ids = InboundMessage::query()->lost()->orderBy('id')->limit(200)->lockForUpdate()->pluck('id');
        InboundMessage::query()->whereKey($ids->all())->update(['status' => InboundStatus::Received, 'hold_reason' => null]);

        return $ids;
    }

    public function isRegistered(string $providerEmailId): bool
    {
        return InboundMessage::query()->where('provider_email_id', $providerEmailId)->exists();
    }
}
