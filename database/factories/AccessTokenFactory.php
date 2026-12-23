<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\TokenScope;
use Andremellow\Feedback\Models\AccessToken;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<AccessToken> */
class AccessTokenFactory extends Factory
{
    protected $model = AccessToken::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'Assistant',
            'token_hash' => hash('sha256', Str::random(40)),
            'scope' => TokenScope::Routine,
            'admin_id' => '1',
            'expires_at' => now()->addDays(30),
        ];
    }

    public function support(): static
    {
        return $this->state(['scope' => TokenScope::Support]);
    }

    public function revoked(): static
    {
        return $this->state(['revoked_at' => now()]);
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }
}
