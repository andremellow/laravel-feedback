<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Exceptions\MissingConfiguration;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Routing\UrlGenerator;

/**
 * Links signed with their own key and without an end date: they keep working when the app key changes.
 * The address comes from app.url and never from the current request, whose host anyone can forge.
 */
final readonly class UnsubscribeLink
{
    public function __construct(private Config $config, private UrlGenerator $url) {}

    public function for(string $recipientCode): string
    {
        $path = $this->url->route('feedback.unsubscribe', ['recipient' => $recipientCode, 'signature' => $this->sign($recipientCode)], absolute: false);

        return rtrim((string) $this->config->get('app.url'), '/').$path;
    }

    public function isValid(string $recipientCode, mixed $signature): bool
    {
        return is_string($signature) && hash_equals($this->sign($recipientCode), $signature);
    }

    private function sign(string $recipientCode): string
    {
        $key = $this->config->get('feedback.unsubscribe_key');

        if (! is_string($key) || strlen($key) < 32) {
            throw MissingConfiguration::for('unsubscribe_key', 'a random text with 32 characters or more');
        }

        return hash_hmac('sha256', 'unsubscribe|'.$recipientCode, $key);
    }
}
