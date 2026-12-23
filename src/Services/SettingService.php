<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Models\Setting;

/** The single row of settings. Without it, sending is off. */
final readonly class SettingService
{
    private const int ROW = 1;

    public function sendingEnabled(): bool
    {
        return Setting::query()->whereKey(self::ROW)->where('sending_enabled', true)->exists();
    }

    public function setSending(bool $enabled): void
    {
        Setting::query()->updateOrCreate(['id' => self::ROW], ['sending_enabled' => $enabled, 'enabled_at' => $enabled ? now() : null]);
    }
}
