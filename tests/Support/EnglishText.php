<?php

namespace Tests\Support;

/**
 * Finds words people read that are typed straight into a view, a script or a PHP file instead of going through __().
 * It reads the source, so a dialog that opens rarely or a message that shows once a year is checked as well.
 */
final class EnglishText
{
    /** @var array<string, true> texts with a translation: one that is stored in a list and goes through __() later is fine */
    public static array $translated = [];

    /** Attributes whose value is read by a person. */
    private const SPOKEN = 'placeholder|title|subtitle|aria-label|aria-description|aria-roledescription|alt|label|heading|text|message|description|summary|empty|hint|note|lead|page-title|data-confirm|data-confirm-message|data-prompt-password|data-prompt-label|data-copied-text|data-title|data-label|data-text|data-message|content';

    /** Names and technical words that are the same in every language. */
    private const NAMES = 'LinkHop|HEL\.ink|HOP ID|HOP|BioHop|PixelHop|NoteHop|FileHop|PayHop|Imperium|GitHub|Google Play|Google Ads|Google Safe Browsing|Google|App Store|Play Store|Microsoft Store|Mac App Store|Microsoft|WhatsApp Business|WhatsApp|Telegram|Instagram|TikTok|YouTube|Spotify|Twitter|Facebook|LinkedIn|Discord|Slack|Shopee|Tokopedia|Zoom|ShareX|Flameshot|Greenshot|Alfred|Cloudflare Turnstile|Cloudflare|Turnstile|Android|iPhone|iPad|iOS|macOS|Windows|Linux|ChromeOS|Chrome|Mobile Safari|Safari|Firefox|Edge|Opera|Samsung Internet|cURL|Python|Node\.js|JavaScript|Webhooks?|Wi-Fi|WPA2?|WPA3|WEP|vCard|OpenGraph|Open Graph|UTM|URLs?|UTC|QR|API|CSV|PNG|SVG|PDF|JPG|JPEG|WEBP|WebP|JSON|HTTPS?|HTML|IPv[46]|IP|IDN|ID|A\/B|MIT License|MIT|PHP|Laravel|bash|px|Esc|Ctrl K|Ctrl|Enter|Slug|Status|Tag|Link in Bio|FAQ|README|SECURITY\.md';

    /** @return list<string> "line: text" for every piece of English in a Blade view */
    public static function inBlade(string $source): array
    {
        $found = [];
        $blank = fn (string $text): string => (string) preg_replace('/[^\n]/', ' ', $text);
        $drop = function (string $pattern, ?callable $look = null) use (&$source, $blank): void {
            $source = (string) preg_replace_callback($pattern, function ($m) use ($look, $blank) {
                if ($look) {
                    $look($m[0][0], $m[0][1]);
                }

                return $blank($m[0][0]);
            }, $source, -1, $n, PREG_OFFSET_CAPTURE);
        };
        $line = function (int $at) use (&$original): int {
            return substr_count($original, "\n", 0, $at) + 1;
        };
        $original = $source;
        $code = function (string $text, int $at) use (&$found, $line): void {
            foreach (self::literals($text) as [$literal, $offset]) {
                if (self::isEnglish($literal, true)) {
                    $found[] = [$line($at + $offset), $literal];
                }
            }
        };

        $drop('/\{\{--.*?--\}\}/s');
        $drop('/<!--.*?-->/s');
        $drop('/<(style|svg|pre|code)\b.*?<\/\1>/s');
        // @js(...) and friends first: their text may hold quotes that would end an attribute.
        foreach (['/@php\b(?!\s*\().*?@endphp/s', '/\{!!.*?!!\}/s', '/\{\{.*?\}\}/s', '/@[a-zA-Z]+\s*(\((?:[^()\'"]|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|(?1))*\))/s'] as $pattern) {
            $drop($pattern, $code);
        }
        $drop('/<script\b.*?<\/script>/s', $code);
        // Tags: attributes that are read aloud or shown, and the strings inside Alpine expressions.
        $drop('/<\/?[a-zA-Z](?:[^<>"\']|"[^"]*"|\'[^\']*\')*>/s', function (string $tag, int $at) use (&$found, $line, $code): void {
            preg_match_all('/\s([:@a-zA-Z][\w:.@-]*)\s*=\s*("([^"]*)"|\'([^\']*)\')/s', $tag, $attributes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($attributes as $a) {
                $name = $a[1][0];
                $value = substr($a[2][0], 1, -1);
                if (preg_match('/^(:|@|x-)/', $name)) {
                    $code($value, $at + $a[2][1] + 1);
                } elseif (preg_match('/^('.self::SPOKEN.')$/', $name) && self::isEnglish($value) && ! ($name === 'content' && ! preg_match('/(description|title)["\']/', $tag)) && ! (str_starts_with($tag, '<x-') && isset(self::$translated[$value]))) {
                    $found[] = [$line($at + $a[2][1]), $name.'="'.$value.'"'];
                }
            }
        });
        foreach (preg_split('/ {3,}|\n/', (string) preg_replace('/@[a-zA-Z]+/', ' ', $source), -1, PREG_SPLIT_OFFSET_CAPTURE) as [$text, $at]) {
            if (self::isEnglish(html_entity_decode($text, ENT_QUOTES | ENT_HTML5))) {
                $found[] = [$line($at), trim($text)];
            }
        }
        usort($found, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_map(fn ($f) => $f[0].': '.trim((string) preg_replace('/\s+/', ' ', $f[1])), $found);
    }

    /** @return list<string> */
    public static function inScript(string $source): array
    {
        $found = [];
        foreach (self::literals($source) as [$literal, $at]) {
            if (self::isEnglish($literal, true)) {
                $found[] = (substr_count($source, "\n", 0, $at) + 1).': '.trim((string) preg_replace('/\s+/', ' ', $literal));
            }
        }

        return $found;
    }

    /**
     * The quoted strings of PHP or JavaScript code, without comments and without what a translation call is given.
     *
     * @return list<array{0: string, 1: int}>
     */
    private static function literals(string $code): array
    {
        preg_match_all('/(?<comment>\/\*.*?\*\/|(?<![:\'"\\\\])\/\/[^\n]*)|(?<call>(?:\b__|\btrans|\btrans_choice|@lang|\bconsole\.\w+|\bnew Error|\bLog::\w+|\breport)\(\s*)?(?<text>\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|`(?:[^`\\\\]|\\\\.)*`)/s', $code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $out = [];
        foreach ($m as $one) {
            if (! isset($one['text']) || $one['text'][1] < 0 || ($one['call'][0] ?? '') !== '') {
                continue;
            }
            $before = substr($code, max(0, $one['text'][1] - 40), min(40, $one['text'][1]));
            // 'Key' => or .includes('Mozilla'): a name in code. An array key can still be a word, but then its value is shown.
            if (preg_match('/(?:===?|!==?|\[|\.(?:includes|startsWith|test|querySelector(?:All)?|match|getItem|setItem|add|remove|dispatch|key)\()\s*$/', $before) && ! str_contains(trim($one['text'][0], '\'"`'), ' ')) {
                continue;
            }
            // copy['…'] is the list of translated texts a scene is given; { 'Accept': … } is a header.
            $after = ltrim(substr($code, $one['text'][1] + strlen($one['text'][0]), 4));
            if (preg_match('/\bcopy\[$/', $before) || (str_starts_with($after, ':') && ! str_starts_with($after, '::') && preg_match('/[{,]\s*$/', $before))) {
                continue;
            }
            $out[] = [stripslashes(substr($one['text'][0], 1, -1)), $one['text'][1]];
        }

        return $out;
    }

    /** Whether somebody would read this as English. In code, only strings that look like a sentence or a label count. */
    public static function isEnglish(string $text, bool $inCode = false): bool
    {
        if ($inCode && isset(self::$translated[$text])) {
            return false;
        }
        $text = trim((string) preg_replace(['/\$\{[^}]*\}/', '/<[^>]*>/', '/https?:\/\/\S*|\S+@\S+\.\w+|\b[\w-]+\.(?:com|ink|id|org|example)\b\S*/'], ' ', $text));
        if ($inCode && (! preg_match('/^[^a-z]*[A-Z][a-z]+|[a-z]{2,} [a-z]{2,}.*[.!?…]$/', $text) || preg_match('/[{};=]|\\\\|^[A-Z][A-Za-z]*[A-Z][A-Za-z]*$|^[A-Z][\w]*-[A-Z]|::|^#|^\//', $text))) {
            return false;
        }
        // expires_at, /api/shorten, link.created, custom-slug, #ffffff: written the same way everywhere
        if (preg_match('/^\W*[a-z0-9]*[_.\/:#-][\w.\/:-]*$/', $text)) {
            return false;
        }
        $text = (string) preg_replace('/(?<![A-Za-z])(?:'.self::NAMES.')(?![A-Za-z])/', ' ', $text);

        return preg_match('/[A-Za-z]{3,}/', $text) === 1;
    }
}
