<?php

namespace Andremellow\Feedback\Http\Requests;

use Andremellow\Feedback\Support\UnsubscribeLink;
use Illuminate\Foundation\Http\FormRequest;

class UnsubscribeRequest extends FormRequest
{
    public function authorize(UnsubscribeLink $link): bool
    {
        return $link->isValid($this->recipientCode(), $this->query('signature'));
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }

    public function recipientCode(): string
    {
        return (string) $this->route('recipient');
    }
}
