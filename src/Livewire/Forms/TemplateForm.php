<?php

namespace Andremellow\Feedback\Livewire\Forms;

use Andremellow\Feedback\Models\Template;
use Andremellow\Feedback\Support\TemplateText;
use Livewire\Form;

final class TemplateForm extends Form
{
    public string $key = '';

    public string $locale = '';

    public string $purpose = '';

    public string $subject = '';

    public string $body = '';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return TemplateText::rules();
    }

    /** The text being written or, when there is none, the one in use. */
    public function load(Template $template): void
    {
        $version = $template->draftVersion ?? $template->publishedVersion;

        $this->fill([
            'key' => $template->key,
            'locale' => $template->locale,
            'purpose' => (string) $template->purpose,
            'subject' => (string) $version?->subject,
            'body' => (string) $version?->body,
        ]);
    }
}
