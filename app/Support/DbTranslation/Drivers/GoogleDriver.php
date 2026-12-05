<?php

namespace App\Support\DbTranslation\Drivers;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Cloud Translation (Basic, v2) with an API key. The first 500k
 * characters a month are free; usage beyond that is billed, so keep the
 * monthly budget (config/db-translation.php default_budgets) in place.
 */
class GoogleDriver implements TranslatorDriver
{
    protected const ENDPOINT = 'https://translation.googleapis.com/language/translate/v2';

    public function __construct(protected ?string $key)
    {
    }

    public function translate(array $texts, string $from, string $to, bool $html): array
    {
        $keys = array_keys($texts);

        try {
            $response = Http::timeout(60)
                ->asJson()
                ->post(self::ENDPOINT . '?key=' . urlencode((string) $this->key), [
                    'q' => array_values($texts),
                    'source' => $from,
                    'target' => $to,
                    'format' => $html ? 'html' : 'text',
                ]);
        } catch (\Illuminate\Http\Client\ConnectionException $exception) {
            throw new ProviderUnavailableException('Google Translate unreachable: ' . $exception->getMessage(), 0, $exception);
        }

        if (!$response->successful()) {
            $message = 'Google Translate HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 500);

            if (ProviderUnavailableException::isUnavailableStatus($response->status())) {
                throw new ProviderUnavailableException($message);
            }

            throw new RuntimeException($message);
        }

        $results = $response->json('data.translations');

        if (!is_array($results) || count($results) !== count($keys)) {
            throw new RuntimeException('Google Translate returned an unexpected response.');
        }

        $out = [];

        foreach ($keys as $i => $key) {
            $text = $results[$i]['translatedText'] ?? null;

            if (!is_string($text)) {
                throw new RuntimeException('Google Translate response is missing item ' . $i . '.');
            }

            $out[$key] = $text;
        }

        return $out;
    }

    public function isConfigured(): bool
    {
        return (bool) $this->key;
    }

    public function maxItems(): int
    {
        return 128;
    }

    public function maxChars(): int
    {
        return 25000;
    }
}
