<?php

namespace Andremellow\Feedback\Database\Factories;

use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Models\Template;
use Andremellow\Feedback\Models\TemplateVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TemplateVersion> */
class TemplateVersionFactory extends Factory
{
    protected $model = TemplateVersion::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'template_id' => Template::factory(),
            'version' => 1,
            'subject' => 'How was it?',
            'body' => "Hi!\n\nHow was it?",
            'status' => TemplateVersionStatus::Draft,
        ];
    }
}
