<?php

namespace Andremellow\Feedback\Support;

use Normalizer;

/**
 * Prepares what a person wrote for the assistant: drops the quoted history and the signature,
 * and hides e-mails, phones, links, documents and long numbers. It does not recognise names.
 */
final class ReplyFilter
{
    /** Longer messages stay whole in the panel up to this size; the rest is cut. */
    public const int MAX_LENGTH = 20000;

    private const string HISTORY = '/^[ \t]*(?:'
        .'(?:Em|On|El|Le|Am)\b[^\n]{4,200}(?:\n(?![ \t]*(?:Em|On|El|Le|Am)\b)[^\n]{1,200}){0,2}?(?:escreveu|wrote|escribió|a écrit|schrieb)[ \t]*:[ \t]*$'
        .'|-{2,}[ \t]*(?:Mensagem original|Original Message|Mensagem encaminhada|Forwarded message)[ \t]*-{2,}'
        .'|_{20,}[ \t]*$'
        .'|\*?(?:De|From|Von)\*?:\*?[^\n]{1,300}\n[ \t]*\*?(?:Enviado|Enviada|Sent|Date|Data|Para|To|Gesendet)\b[^\n]{0,40}:'
        .')/miu';

    private const string SIGNATURE = '/^(?:--[ \t]*$|[ \t]*(?:Get Outlook for|Obter o Outlook)\b|[ \t]*(?:Enviad[oa] (?:do|da|de|pelo|pela|via)(?: (?:meu|minha|o|a))?|Sent (?:from|via)(?: my| the)?) '
        .'(?:iPhone|iPad|iPod|Mac|Android|Samsung|Galaxy|Motorola|Moto|Xiaomi|Redmi|Poco|Huawei|LG|Pixel|OnePlus|BlackBerry|Windows|Outlook|Yahoo|Gmail|Proton|E?-?mail|celular|telefone|smartphone|tablet|aparelho|dispositivo|mobile|(?:cell )?phone|device)\b(?: [^\s,.?!<]+){0,4}(?: ?<[^>\n]*>)?\.?[ \t]*$)/miu';

    private const string END = '[ \t]*[,.!]*)[ \t]*\n(?:[ \t]*\n)*';

    /** After these words, short lines at the end are a signature. */
    private const string CLOSING = '/^([ \t]*(?:(?:um |grande |forte )*abra[çc]os?|abs|atenciosamente|att|cordialmente|beijos?|bjs?|best(?: regards)?|(?:kind )?regards|cheers|sincerely)'.self::END
        .'(?:[^\n]{1,60}(?:\n|\z)){1,5}\s*\z/iu';

    /** People also thank in the middle of a message, so here what follows must look like a name. */
    private const string THANKS = '/^([ \t]*(?:(?:muito )?obrigad[oa]|valeu|grat[oa]|thanks|thank you)'.self::END
        .'[ \t]*(?:\p{L}+|(?-i:\p{Lu}[\p{L}\'’.\-]*(?: (?:d[aeo]s?|e|\p{Lu}[\p{L}\'’.\-]*)){1,5}))[ \t]*(?:\n|\z)(?:[^\n]{0,60}(?:\n|\z)){0,4}\s*\z/iu';

    private const string POSTSCRIPT = '/^[ \t]*(?:P\.?S|Obs|N\.?B)\b.*\z/imsu';

    private const string GOES_ON = '/\A\s*(?:por[ée]m|mas|s[óo]|porqu[eê]|agora|tamb[ée]m|ali[áa]s|ainda|enfim|quando|como|tenho|queria|gostaria|but|however|also|and|though|still|when)\b|(?<!\p{L})(?:n[ãa]o|nunca|not|never|\p{L}+n[\'’]t)(?!\p{L})/iu';

    private const string URL = '~\b(?:https?|ftp)\s?:\s?/\s?/\s?[^\s<>"]+|\bwww\s?\.\s?[^\s<>"]+|\b(?:wa|t)\.me/[^\s<>"]*~iu';

    private const string EMAIL = '/(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]++\s?@\s?[\p{L}\p{N}\-]+(?:\s?\.\s?[\p{L}\p{N}\-]+)*'
        .'|(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]++\s*[(\[{]?\s*\b(?:arroba|at)\b\s*[)\]}]?\s*[\p{L}\p{N}\-]+(?:\s*(?:[(\[{]\s*(?:ponto|dot)\s*[)\]}]|\s(?:ponto|dot)\s|\.)\s*[\p{L}\p{N}\-]{2,})+'
        .'|(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]++\s*[(\[{]?\s*\barroba\b\s*[)\]}]?\s*(?:gmail|hotmail|outlook|yahoo|icloud|live|msn|uol|bol|terra|proton)\b/iu';

    private const string DOCUMENT = '/(?<!\d)(?:\d{3}[ .]?\d{3}[ .]?\d{3}[ \-.]?\d{2}|\d{2}[ .]?\d{3}[ .]?\d{3}[ \/]?\d{4}[ \-]?\d{2})(?!\d)/u';

    private const string PHONE = '/(?<![\d])(?:\+\d|\(\d{2,3}\)\s?\d|\d{2}[ \-.]9?\d{4}[ \-.]?\d{4}(?!\d)|9\d{4}[ \-.]\d{4}(?!\d))[\d\s().\-\/]{0,24}/u';

    /** Random keys, such as the ones used to receive a Pix. */
    private const string RANDOM_KEY = '/(?<![0-9a-z])[0-9a-f]{8}(?:-?[0-9a-f]{4}){3}-?[0-9a-f]{12}(?![0-9a-z])/iu';

    /** Null when nothing readable is left. */
    public function filter(string $text): ?string
    {
        // Long runs of spaces say nothing and make the patterns below slow.
        $text = (string) preg_replace(['/[ \t]{2,}/', '/\n(?:[ \t]?\n){2,}/'], [' ', "\n\n"], self::normalize($text));
        $text = $this->withoutHistory($text);
        $text = $this->withoutSignature($text);
        $text = $this->redact($text);
        $text = trim((string) preg_replace(['/[ \t]+$/mu', '/\n{3,}/u'], ['', "\n\n"], $text));

        return preg_match('/[\p{L}\p{N}\p{So}]/u', (string) preg_replace('/\[(?:email|link|phone|document|number)\]/', '', $text)) === 1 ? $text : null;
    }

    /** One form for every way of writing the same thing, without characters nobody can see. */
    public static function normalize(string $text): string
    {
        $text = mb_substr(mb_scrub($text, 'UTF-8'), 0, self::MAX_LENGTH);
        // One character can become many.
        $text = mb_substr(Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text, 0, self::MAX_LENGTH);
        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", $text);

        return (string) preg_replace(['/[\p{Cf}\x{FE00}-\x{FE0F}\x{20E3}\x{115F}\x{1160}\x{3164}]/u', '/[^\P{Cc}\n\t]/u', '/[^\S\n\t]/u'], ['', '', ' '], $text);
    }

    private function withoutHistory(string $text): string
    {
        preg_match_all(self::HISTORY, $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($matches as [[$header, $offset]]) {
            // "Em resumo, o que meu chefe escreveu:" is the person talking. A mail program writes an address or a date.
            if (preg_match('/^[ \t]*(?:Em|On|El|Le|Am)\b/iu', $header) === 1 && preg_match('/[<@]|\d\D+\d/', $header) !== 1) {
                continue;
            }

            $after = substr($text, $offset + strlen($header));

            // Someone who answers below the quote marks it with ">"; otherwise all that follows is history.
            $text = substr($text, 0, $offset).(preg_match('/^[ \t]*>/m', $after) === 1 ? $after : '');

            break;
        }

        return (string) preg_replace('/^[ \t]*>[^\n]*(?:\n|\z)/m', '', $text);
    }

    private function withoutSignature(string $text): string
    {
        if (preg_match(self::SIGNATURE, $text, $match, PREG_OFFSET_CAPTURE) === 1) {
            $text = substr($text, 0, $match[0][1]);
        }

        $lines = explode("\n", rtrim($text));

        // Only the end of the message can be a signature.
        for ($line = max(0, count($lines) - 8); $line < count($lines); $line++) {
            $end = implode("\n", array_slice($lines, $line));

            if (preg_match(self::CLOSING, $end, $match) === 1 || preg_match(self::THANKS, $end, $match) === 1) {
                $signature = substr($end, strlen($match[1]));
                $postscript = preg_match(self::POSTSCRIPT, $signature, $note) === 1 ? $note[0] : '';

                if (! self::speaks(substr($signature, 0, strlen($signature) - strlen($postscript)))) {
                    return implode("\n", [...array_slice($lines, 0, $line), $match[1], $postscript]);
                }
            }
        }

        return $text;
    }

    /** Losing a complaint is worse than keeping a name, so what reads like a sentence is no signature. */
    private static function speaks(string $signature): bool
    {
        if (preg_match(self::GOES_ON, $signature) === 1) {
            return true;
        }

        foreach (explode("\n", $signature) as $line) {
            $words = preg_match_all('/(?<![\p{L}\p{N}])(?!(?:d[aeo]s?|e|of|and)\b)\p{Ll}+/u', $line);

            if ($words >= 3 || ($words >= 2 && preg_match('/[.?!…][ \t]*$/u', $line) === 1)) {
                return true;
            }
        }

        return false;
    }

    private function redact(string $text): string
    {
        $text = (string) preg_replace(
            [self::URL, self::EMAIL, '~'.TextPatterns::DOMAIN.'~iu', self::RANDOM_KEY, self::DOCUMENT, self::PHONE],
            ['[link]', '[email]', '[link]', '[number]', '[document]', '[phone] '],
            $text,
        );

        return TextPatterns::hideLongNumbers($text, '[number]');
    }
}
