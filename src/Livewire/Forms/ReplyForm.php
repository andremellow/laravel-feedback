<?php

namespace Andremellow\Feedback\Livewire\Forms;

use Andremellow\Feedback\Support\ReplyText;
use Livewire\Form;

final class ReplyForm extends Form
{
    /** The draft being edited, or null when nobody is editing. */
    public ?string $draft = null;

    public string $body = '';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:'.ReplyText::MAX_LENGTH]];
    }
}
