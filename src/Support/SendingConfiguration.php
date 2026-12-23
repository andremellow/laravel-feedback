<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Exceptions\MissingConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;

/** Sender, reply addresses and sending hours. */
final readonly class SendingConfiguration
{
    public function __construct(private Config $config) {}

    /** @return list<string> Configuration keys that are missing or too short. Without them nothing may leave. */
    public function missing(): array
    {
        $minimum = ['from' => 3, 'reply_domain' => 3, 'hash_key' => 32, 'unsubscribe_key' => 32, 'resend.send_key' => 1];

        return array_values(array_filter(
            array_keys($minimum),
            fn (string $key): bool => ! is_string($this->config->get("feedback.{$key}")) || strlen($this->config->get("feedback.{$key}")) < $minimum[$key],
        ));
    }

    public function canReceive(): bool
    {
        return array_filter(['reply_domain', 'hash_key', 'resend.read_key'], fn (string $key): bool => ! is_string($this->config->get("feedback.{$key}")) || $this->config->get("feedback.{$key}") === '') === [];
    }

    public function from(): string
    {
        return $this->required('from', 'the sender shown to people');
    }

    public function replyAddress(string $replyToken): string
    {
        return "r-{$replyToken}@".$this->replyDomain();
    }

    /**
     * The conversation token inside our own address, or null for any other address.
     */
    public function replyToken(string $address): ?string
    {
        $pattern = '/\Ar-([a-f0-9]{32})@'.preg_quote($this->replyDomain(), '/').'\z/';

        return preg_match($pattern, (string) MailAddress::bare($address), $match) === 1 ? $match[1] : null;
    }

    public function isReplyAddress(string $address): bool
    {
        return str_ends_with((string) MailAddress::bare($address), '@'.$this->replyDomain());
    }

    /** Replies follow a person's click and may leave at any time; automatic messages only in these hours. */
    public function windowIsOpen(CarbonImmutable $now): bool
    {
        [$from, $until] = $this->config->get('feedback.window');
        $hour = $now->setTimezone($this->config->get('feedback.timezone'))->hour;

        return $hour >= $from && $hour < $until;
    }

    private function replyDomain(): string
    {
        return strtolower($this->required('reply_domain', 'the subdomain that receives replies'));
    }

    private function required(string $key, string $expected): string
    {
        $value = $this->config->get("feedback.{$key}");

        return is_string($value) && $value !== '' ? $value : throw MissingConfiguration::for($key, $expected);
    }
}
