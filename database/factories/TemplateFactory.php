<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\Channel;
use Andremellow\Feedback\Models\Template;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Template> */
class TemplateFactory extends Factory
{
    protected $model = Template::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => 'welcome_'.Str::lower(Str::random(6)),
            'channel' => Channel::Email,
            'purpose' => 'Ask how it was to get started',
            'locale' => 'pt',
        ];
    }
}
