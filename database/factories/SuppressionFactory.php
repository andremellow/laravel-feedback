<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Models\Suppression;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Suppression> */
class SuppressionFactory extends Factory
{
    protected $model = Suppression::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'address_hash' => hash('sha256', Str::random(20)),
            'reason' => SuppressionReason::Unsubscribed,
        ];
    }
}
