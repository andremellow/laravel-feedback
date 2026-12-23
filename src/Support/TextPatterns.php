<?php

namespace Andremellow\Feedback\Support;

/** Patterns shared by the filter of received text and the check of proposed text. */
final class TextPatterns
{
    private const string LONG_NUMBER = '/(?<!\d)\d(?:[\s().,;:_*\-–—\/|]{0,3}\d){7,}/u';

    /** A date, one or two times or one or two years also have eight digits. */
    private const string CALENDAR = '/\A(?:(?:0?[1-9]|[12]\d|3[01])[\/.\-](?:0?[1-9]|[12]\d|3[01])[\/.\-](?:19|20)\d{2}|(?:[01]?\d|2[0-3]):[0-5]\d(?:[ \-–—\/]{1,3}(?:[01]?\d|2[0-3]):[0-5]\d)?|(?:19|20)\d{2}(?:, ?| ?[\-–—\/] ?)(?:19|20)\d{2})\z/u';

    /** A site without "http". Only well known endings, and never a full stop followed by a space: that is a sentence. */
    public const string DOMAIN = '(?<![\p{L}\p{N}@])(?:[\p{L}\p{N}](?:[\p{L}\p{N}\-]{0,61}[\p{L}\p{N}])?(?:\s?\.|\s\.\s|\s?(?:\[\s?(?:\.|dot|ponto)\s?\]|\(\s?(?:\.|dot|ponto)\s?\))\s?)){1,5}'
        .'(?:com|net|org|br|io|app|dev|me|co|info|biz|gov|edu|xyz|site|online|store|shop|link|click|top|club|live|page|web|cloud|tech|ai|tv|ly|gl|gg|cc|to|us|uk|eu|pt|de|fr|es|it|ru|cn|in|ar|mx|cl)'
        .'(?![\p{L}\p{N}\-])(?:[/?#:][^\s<>"]*)?';

    /** Eight digits or more, however they are separated, dates included. */
    public static function hasLongNumber(string $text): bool
    {
        return preg_match(self::LONG_NUMBER, $text) === 1;
    }

    /** Dates and times stay: people need them to tell what happened. */
    public static function hideLongNumbers(string $text, string $replacement): string
    {
        return (string) preg_replace_callback(self::LONG_NUMBER, fn (array $match): string => preg_match(self::CALENDAR, $match[0]) === 1 ? $match[0] : $replacement, $text);
    }
}
