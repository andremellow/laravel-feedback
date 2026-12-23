<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Models\QuotaCounter;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuotaCounter> */
class QuotaCounterFactory extends Factory
{
    protected $model = QuotaCounter::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'period' => now('UTC')->format('Y-m-d'),
            'kind' => QuotaKind::Account,
            'count' => 0,
        ];
    }
}
