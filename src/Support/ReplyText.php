<?php

namespace Andremellow\Feedback\Support;

use Normalizer;

/**
 * What a reply may contain: plain words. It is an extra barrier against a text that leads the
 * person outside; the main one is the administrator who reads it.
 */
final class ReplyText
{
    public const int MAX_LENGTH = 2000;

    private const array FORBIDDEN = [
        // Characters nobody sees or that change the direction of the text. An emoji may keep its variation mark.
        '/[\p{Cf}\p{Co}\p{Cn}\p{Zl}\p{Zp}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{2800}\x{3164}\x{FE00}-\x{FE0E}]|[^\P{Cc}\n\t]|(?<![\p{So}\p{Sm}\p{Po}\p{N}])\x{FE0F}|\p{M}{3,}/u',
        // Links, sites and schemes.
        '~//|\bwww\b|\b(?:https?|ftp|mailto|tel|sms|javascript|whatsapp|tg)\s?:~iu',
        '~[\p{L}\p{N}][.\x{3002}]\p{L}{2,}~u',
        '~'.TextPatterns::DOMAIN.'~iu',
        '~[\[({]\s*(?:\.|dot|ponto)\s*[\])}]~iu',
        '~\b(?:ponto|dot)\s+(?:com|net|org|app|io|br)(?=\s+(?:ponto|dot|barra|slash|br)\b|\s*(?:[.,;:!?)\n]|\z))~iu',
        '~\d{1,3}(?:\.\d{1,3}){3}~',
        '~\]\s*\(~',
        // Addresses, HTML and entities.
        '~@|\barroba\b~iu',
        '~<\s*[\p{L}/!?]|&(?:#|[a-z]{2,8};)~iu',
    ];

    /** The text ready to be stored, or null when it cannot be used. */
    public static function clean(string $text): ?string
    {
        if (strlen($text) > self::MAX_LENGTH * 8 || ! mb_check_encoding($text, 'UTF-8')) {
            return null;
        }

        $text = trim((string) Normalizer::normalize(str_replace(["\r\n", "\r"], "\n", $text), Normalizer::FORM_C));
        // The strict form is only for checking: storing it would turn "1º" into "1o".
        $strict = (string) Normalizer::normalize($text, Normalizer::FORM_KC);

        if (mb_strlen($strict) > self::MAX_LENGTH || preg_match('/\p{L}/u', $strict) !== 1) {
            return null;
        }

        foreach ([$text, $strict] as $form) {
            foreach (self::FORBIDDEN as $pattern) {
                if (preg_match($pattern, $form) !== 0) {
                    return null;
                }
            }

            if (TextPatterns::hasLongNumber($form)) {
                return null;
            }
        }

        return $text;
    }
}
