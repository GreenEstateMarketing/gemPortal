<?php

namespace App\Support\DbTranslation\Drivers;

use RuntimeException;

/** Used until a provider key is configured: nothing is translated. */
class NullDriver implements TranslatorDriver
{
    public function translate(array $texts, string $from, string $to, bool $html): array
    {
        throw new RuntimeException('No translation provider configured (services.translator.driver = null).');
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function maxItems(): int
    {
        return 1;
    }

    public function maxChars(): int
    {
        return 1;
    }
}
