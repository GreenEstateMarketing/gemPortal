<?php

namespace App\Console\Commands;

use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Repositories\Interfaces\CurrencyInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refreshes re_currencies.exchange_rate from a free public feed.
 *
 * Rates the feed has already set (rate_synced_at not NULL) are protected:
 * a jump of more than services.exchange_rates.max_change is skipped as bad
 * data unless --force. Rates entered by hand are always replaced.
 *
 * Every rate is stored as "units of this currency per 1 USD" (USD itself is
 * always 1), which is what convert_price() expects. Currencies are matched by
 * their title, which must be the ISO 4217 code (PKR, USD, AED...).
 */
class UpdateExchangeRates extends Command
{
    protected $signature = 'currency:update-rates {--force : Also accept a big jump in a rate the feed has already set before}';

    protected $description = 'Update currency exchange rates (USD base) from a free public API';

    public function handle(CurrencyInterface $currencyRepository): int
    {
        $rates = $this->fetchRates();

        if ($rates === null) {
            $this->error('No exchange-rate provider answered. Existing rates were left unchanged.');
            Log::error('currency:update-rates: every provider failed, rates unchanged.');

            return self::FAILURE;
        }

        $maxChange = (float) config('services.exchange_rates.max_change', 0.5);
        $updated = 0;

        foreach (Currency::query()->get() as $currency) {
            $code = strtoupper(trim((string) $currency->title));
            $newRate = $code === 'USD' ? 1.0 : Arr::get($rates, $code);

            if (! is_numeric($newRate) || $newRate <= 0) {
                $this->warn("$code: no rate in feed, skipped.");
                Log::warning("currency:update-rates: no usable rate for [$code], skipped.");

                continue;
            }

            $newRate = round((float) $newRate, 6);
            $oldRate = (float) $currency->exchange_rate;

            // The safety check only protects rates the feed has set before.
            // A hand-entered or never-synced rate (rate_synced_at NULL) is
            // simply replaced, however far off it was.
            if (! $this->option('force') && $currency->rate_synced_at && $oldRate > 0 && $code !== 'USD'
                && abs($newRate - $oldRate) / $oldRate > $maxChange) {
                $this->warn("$code: $oldRate -> $newRate moves more than " . ($maxChange * 100) . '%, skipped (use --force to accept).');
                Log::warning("currency:update-rates: [$code] $oldRate -> $newRate exceeds max change, skipped.");

                continue;
            }

            if (abs($newRate - $oldRate) < 0.000001) {
                $this->line("$code: $newRate (unchanged)", null, 'v');

                // Same as the feed: mark it synced once (no write every hour).
                if (! $currency->rate_synced_at) {
                    $currency->rate_synced_at = now();
                    $currencyRepository->createOrUpdate($currency);
                }

                continue;
            }

            $currency->exchange_rate = $newRate;
            $currency->rate_synced_at = now();
            // Saving through the repository flushes CurrencyCacheDecorator's cache.
            $currencyRepository->createOrUpdate($currency);
            $updated++;

            $this->info("$code: $oldRate -> $newRate");
        }

        if ($updated) {
            Cache::forget('wizard_ref_currencies');
        }

        $this->info("Done, $updated rate(s) updated.");

        return self::SUCCESS;
    }

    /**
     * Rates keyed by upper-case ISO code, from the first provider that works.
     */
    protected function fetchRates(): ?array
    {
        $timeout = (int) config('services.exchange_rates.timeout', 20);

        foreach ((array) config('services.exchange_rates.providers', []) as $provider) {
            $url = $provider['url'] ?? null;

            if (! $url) {
                continue;
            }

            try {
                $response = Http::timeout($timeout)->acceptJson()->get($url);

                if (! $response->successful()) {
                    throw new \RuntimeException('HTTP ' . $response->status());
                }

                $rates = match ($provider['type'] ?? null) {
                    // {"date": "...", "usd": {"pkr": 280.1, ...}}
                    'currency_api' => $response->json('usd'),
                    // {"result": "success", "base_code": "USD", "rates": {"PKR": 280.1, ...}}
                    'er_api' => $response->json('result') === 'success' && $response->json('base_code') === 'USD'
                        ? $response->json('rates')
                        : null,
                    default => null,
                };

                if (! is_array($rates) || ! $rates) {
                    throw new \RuntimeException('unexpected response shape');
                }

                $this->line("Using $url", null, 'v');

                return array_change_key_case($rates, CASE_UPPER);
            } catch (Throwable $exception) {
                $this->warn("Provider failed ($url): " . $exception->getMessage());
                Log::warning("currency:update-rates: provider [$url] failed: " . $exception->getMessage());
            }
        }

        return null;
    }
}
