<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Exceptions\MissingConfiguration;
use Illuminate\Contracts\Config\Repository as Config;
use SensitiveParameter;

/** Keyed fingerprints of what must be recognised later but never stored: addresses and tokens. */
final readonly class Fingerprint
{
    public function __construct(private Config $config) {}

    public function address(#[SensitiveParameter] string $email): string
    {
        return $this->hmac('address', mb_strtolower(trim($email)));
    }

    public function token(#[SensitiveParameter] string $token): string
    {
        return $this->hmac('token', $token);
    }

    private function hmac(string $purpose, #[SensitiveParameter] string $value): string
    {
        $key = $this->config->get('feedback.hash_key');

        if (! is_string($key) || strlen($key) < 32) {
            throw MissingConfiguration::for('hash_key', 'a random text with 32 characters or more');
        }

        return hash_hmac('sha256', $purpose.'|'.$value, $key);
    }
}
