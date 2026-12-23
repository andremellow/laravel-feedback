<?php

namespace Andremellow\Feedback\Support;

/** Plain text with one marker, the unsubscribe link. */
final class TemplateText
{
    public const string UNSUBSCRIBE = '{unsubscribe_url}';

    public const int MAX_SUBJECT = 150;

    public const int MAX_BODY = 5000;

    /**
     * What any draft must respect to be saved. An incomplete text may wait; it is refused when published.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'key' => ['required', 'string', 'regex:/\A[a-z0-9_]{1,64}\z/', 'not_regex:/\d{8,}/'],
            'locale' => ['required', 'string', 'regex:/\A[a-zA-Z]{2}([_-][a-zA-Z]{2})?\z/'],
            'subject' => ['present', 'string', 'max:'.self::MAX_SUBJECT],
            'body' => ['present', 'string', 'max:'.self::MAX_BODY],
            'purpose' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Why this text cannot be published.
     *
     * @return array<string, string> Translation keys by field.
     */
    public static function problems(string $subject, string $body): array
    {
        $problems = [];

        if (trim($subject) === '' || mb_strlen($subject) > self::MAX_SUBJECT || preg_match('/[\r\n{}]/', $subject) === 1) {
            $problems['subject'] = 'feedback::panel.templates.problems.subject';
        }

        preg_match_all('/\{[^{}\s]*\}/', $body, $markers);

        if (! in_array(self::UNSUBSCRIBE, $markers[0], true)) {
            $problems['body'] = 'feedback::panel.templates.problems.unsubscribe';
        } elseif (array_diff($markers[0], [self::UNSUBSCRIBE]) !== []) {
            $problems['body'] = 'feedback::panel.templates.problems.marker';
        } elseif (mb_strlen($body) > self::MAX_BODY) {
            $problems['body'] = 'feedback::panel.templates.problems.length';
        }

        return $problems;
    }

    public static function render(string $body, string $unsubscribeUrl): string
    {
        return str_replace(self::UNSUBSCRIBE, $unsubscribeUrl, $body);
    }
}
