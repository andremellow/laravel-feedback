<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Setting> */
class SettingFactory extends Factory
{
    protected $model = Setting::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'id' => 1,
            'sending_enabled' => false,
        ];
    }
}
