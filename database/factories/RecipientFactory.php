<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Models\Recipient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Recipient> */
class RecipientFactory extends Factory
{
    protected $model = Recipient::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'subject_id' => (string) fake()->unique()->numberBetween(1, 1_000_000),
            'address_hash' => hash('sha256', Str::random(20)),
            'locale' => 'pt',
        ];
    }
}
