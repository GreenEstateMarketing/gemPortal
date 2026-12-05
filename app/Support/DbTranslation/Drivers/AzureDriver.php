<?php

namespace App\Support\DbTranslation\Drivers;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Azure AI Translator (Text Translation v3). The free F0 tier allows 2M
 * characters a month and rejects requests past that instead of billing.
 * https://learn.microsoft.com/azure/ai-services/translator/reference/v3-0-translate
 */
class AzureDriver implements TranslatorDriver
{
    protected const ENDPOINT = 'https://api.cognitive.microsofttranslator.com/translate';

    public function __construct(protected ?string $key, protected ?string $region)
    {
    }

    public function translate(array $texts, string $from, string $to, bool $html): array
    {
        $keys = array_keys($texts);

        $headers = ['Ocp-Apim-Subscription-Key' => $this->key];

        if ($this->region) {
            $headers['Ocp-Apim-Subscription-Region'] = $this->region;
        }

        $query = http_build_query([
            'api-version' => '3.0',
            'from' => $from,
            'to' => $to,
            'textType' => $html ? 'html' : 'plain',
        ]);

        try {
            $response = Http::timeout(60)
                ->withHeaders($headers)
                ->post(self::ENDPOINT . '?' . $query, array_map(fn ($text) => ['Text' => $text], array_values($texts)));
        } catch (\Illuminate\Http\Client\ConnectionException $exception) {
            throw new ProviderUnavailableException('Azure Translator unreachable: ' . $exception->getMessage(), 0, $exception);
        }

        if (!$response->successful()) {
            $message = 'Azure Translator HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 500);

            if (ProviderUnavailableException::isUnavailableStatus($response->status())) {
                throw new ProviderUnavailableException($message);
            }

            throw new RuntimeException($message);
        }

        $results = $response->json();

        if (!is_array($results) || count($results) !== count($keys)) {
            throw new RuntimeException('Azure Translator returned an unexpected response.');
        }

        $out = [];

        foreach ($keys as $i => $key) {
            $text = $results[$i]['translations'][0]['text'] ?? null;

            if (!is_string($text)) {
                throw new RuntimeException('Azure Translator response is missing item ' . $i . '.');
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
        return 1000;
    }

    public function maxChars(): int
    {
        // Documented limit is 50,000 per request, but the free F0 tier is
        // throttled to ~33,300 characters per minute (2M/hour spread evenly).
        return 25000;
    }
}
