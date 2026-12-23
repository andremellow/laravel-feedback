<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Models\Recipient;
use Illuminate\Support\Str;

final readonly class RecipientService
{
    /** Creates or refreshes the recipient and keeps it locked until the transaction ends. */
    public function lockForSubject(string $subjectId, string $addressHash, ?string $locale): Recipient
    {
        Recipient::query()->insertOrIgnore([
            'public_code' => (string) Str::ulid(),
            'subject_id' => $subjectId,
            'address_hash' => $addressHash,
            'locale' => $locale,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $recipient = Recipient::query()->where('subject_id', $subjectId)->lockForUpdate()->firstOrFail();
        $recipient->update(['address_hash' => $addressHash, 'locale' => $locale]);

        return $recipient;
    }

    public function findByCode(string $publicCode): ?Recipient
    {
        return Recipient::query()->where('public_code', $publicCode)->first();
    }

    public function lockBySubject(string $subjectId): ?Recipient
    {
        return Recipient::query()->where('subject_id', $subjectId)->lockForUpdate()->first();
    }

    public function knowsAddress(string $addressHash): bool
    {
        return Recipient::query()->where('address_hash', $addressHash)->exists();
    }

    public function unlink(Recipient $recipient): void
    {
        $recipient->update(['subject_id' => null]);
    }
}
