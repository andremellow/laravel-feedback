<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Services\QuotaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class RecordAppMail
{
    public function __construct(private QuotaService $quota) {}

    public function handle(int $messages): void
    {
        DB::transaction(fn () => $this->quota->record($messages, CarbonImmutable::now()), attempts: 3);
    }
}
