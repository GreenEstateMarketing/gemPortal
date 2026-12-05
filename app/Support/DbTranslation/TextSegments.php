<?php

namespace App\Support\DbTranslation;

/**
 * Splits a source text into the pieces that are sent to the translation
 * provider, and puts the translated pieces back together.
 *
 * - Shortcodes are never sent. A paired shortcode is kept whole including
 *   its content ([google-map]DHA Lahore[/google-map] is a map query), so
 *   pages keep working shortcodes.
 * - Small HTML is sent whole in HTML mode (sentence context is kept across
 *   inline tags); shortcodes inside it are wrapped in a notranslate span.
 * - Large HTML is split into its text nodes, which are sent as plain text;
 *   markup and <script>/<style> blocks are kept byte-for-byte.
 * - Leading/trailing whitespace of each piece is kept as is.
 */
class TextSegments
{
    /** A paired shortcode with its content, or a single shortcode tag. */
    public const SHORTCODE_PATTERN = '/\[([a-z][a-z0-9_-]*)(?:\s[^\[\]]*)?\].*?\[\/\1\]|\[\/?[a-z][a-z0-9_-]*(?:\s[^\[\]]*)?\]/is';

    protected const NOTRANSLATE_OPEN = '<span class="notranslate">';

    /**
     * @var array<int, array{lit?: string, unit?: int, lead?: string, trail?: string, encode?: bool, wrapped?: bool}>
     */
    public array $parts = [];

    /** @var array<int, array{text: string, html: bool}> */
    public array $units = [];

    public static function build(string $source, int $wholeHtmlLimit): self
    {
        $segments = new self();

        $isHtml = static::isHtml($source);

        if ($isHtml && mb_strlen($source) <= $wholeHtmlLimit) {
            if (static::isWorthTranslating($source)) {
                $wrapped = preg_replace_callback(
                    self::SHORTCODE_PATTERN,
                    fn ($m) => self::NOTRANSLATE_OPEN . $m[0] . '</span>',
                    $source
                );
                $segments->addUnit($wrapped, true, false, true);
            } else {
                $segments->parts[] = ['lit' => $source];
            }

            return $segments;
        }

        if ($isHtml) {
            // Shortcode blocks first (their content may contain tags), then
            // markup, then the text in between.
            foreach (static::splitShortcodes($source) as [$isShortcode, $chunk]) {
                if ($isShortcode) {
                    $segments->parts[] = ['lit' => $chunk];

                    continue;
                }

                $tokens = preg_split(
                    '/(<script\b.*?<\/script>|<style\b.*?<\/style>|<!--.*?-->|<[^>]+>)/is',
                    $chunk,
                    -1,
                    PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
                );

                foreach ($tokens as $token) {
                    if ($token[0] === '<' && preg_match('/^<.*>$/s', $token)) {
                        $segments->parts[] = ['lit' => $token];
                    } else {
                        $segments->addText($token, true);
                    }
                }
            }

            return $segments;
        }

        foreach (static::splitShortcodes($source) as [$isShortcode, $chunk]) {
            if ($isShortcode) {
                $segments->parts[] = ['lit' => $chunk];
            } else {
                $segments->addText($chunk, false);
            }
        }

        return $segments;
    }

    /**
     * @param  array<int, string>  $translated  unit index => translated text
     */
    public function assemble(array $translated): string
    {
        $out = '';

        foreach ($this->parts as $part) {
            if (isset($part['lit'])) {
                $out .= $part['lit'];

                continue;
            }

            $text = $translated[$part['unit']];

            if (!empty($part['wrapped'])) {
                $text = preg_replace('/<span class=["\']notranslate["\']>(.*?)<\/span>/s', '$1', $text);
            }

            if (!empty($part['encode'])) {
                $text = htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML5, 'UTF-8', false);
            }

            $out .= $part['lead'] . $text . $part['trail'];
        }

        return $out;
    }

    /** Characters that will be sent to the provider. */
    public function chars(): int
    {
        return array_sum(array_map(fn ($u) => mb_strlen($u['text']), $this->units));
    }

    /** Whether the text has anything worth sending (a Latin letter outside tags/shortcodes). */
    public static function isWorthTranslating(string $text): bool
    {
        $visible = preg_replace(self::SHORTCODE_PATTERN, ' ', $text);
        $visible = static::isHtml($visible) ? static::visibleText($visible) : $visible;
        $trimmed = trim($visible);

        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) || filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        // Already Urdu (or other Arabic-script text), e.g. a name that was
        // translated through a lang file before reaching db_trans(): there's
        // nothing to translate, and sending it would only waste characters.
        if (preg_match('/\p{Arabic}/u', $trimmed)) {
            return false;
        }

        return static::hasLatinLetter($trimmed);
    }

    public static function isHtml(string $text): bool
    {
        return str_contains($text, '<') && $text !== strip_tags($text);
    }

    /**
     * @return array<int, array{0: bool, 1: string}> [isShortcode, chunk] in order
     */
    protected static function splitShortcodes(string $text): array
    {
        if (!str_contains($text, '[')) {
            return [[false, $text]];
        }

        preg_match_all(self::SHORTCODE_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE);

        $chunks = [];
        $pos = 0;

        foreach ($matches[0] as [$match, $offset]) {
            if ($offset > $pos) {
                $chunks[] = [false, substr($text, $pos, $offset - $pos)];
            }

            $chunks[] = [true, $match];
            $pos = $offset + strlen($match);
        }

        if ($pos < strlen($text)) {
            $chunks[] = [false, substr($text, $pos)];
        }

        return $chunks;
    }

    protected static function visibleText(string $html): string
    {
        $html = preg_replace('/<script\b.*?<\/script>|<style\b.*?<\/style>|<!--.*?-->/is', ' ', $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected static function hasLatinLetter(string $text): bool
    {
        return (bool) preg_match('/[A-Za-z]/', $text);
    }

    /** Adds a run of text without tags or shortcodes. */
    protected function addText(string $text, bool $fromHtml): void
    {
        $plain = $fromHtml ? html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $text;

        if (!static::hasLatinLetter($plain)) {
            $this->parts[] = ['lit' => $text];

            return;
        }

        $this->addUnit($plain, false, $fromHtml, false);
    }

    protected function addUnit(string $text, bool $html, bool $encode, bool $wrapped): void
    {
        preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m);

        $index = count($this->units);
        $this->units[$index] = ['text' => $m[2], 'html' => $html];
        $this->parts[] = [
            'unit' => $index,
            'lead' => $m[1],
            'trail' => $m[3],
            'encode' => $encode,
            'wrapped' => $wrapped,
        ];
    }
}
