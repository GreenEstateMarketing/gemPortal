<?php

namespace App\Support\DbTranslation\Drivers;

interface TranslatorDriver
{
    /**
     * Translate a batch of texts. Returns translations in the same order and
     * with the same keys. Throws on any failure (the whole batch is retried).
     *
     * @param  array<int, string>  $texts
     * @return array<int, string>
     *
     * @throws \RuntimeException
     */
    public function translate(array $texts, string $from, string $to, bool $html): array;

    /** False when no credentials are set: nothing is sent, rows stay pending. */
    public function isConfigured(): bool;

    /** Max items per request. */
    public function maxItems(): int;

    /** Max total characters per request. */
    public function maxChars(): int;
}
