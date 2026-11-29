<?php

namespace Botble\RealEstate\Supports;

use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Repositories\Interfaces\CurrencyInterface;
use Illuminate\Support\Collection;
use NumberFormatter;
use Throwable;

/**
 * Which currency the current visitor sees prices in.
 *
 * The choice is per visitor and never written to the database: it lives in
 * the `app_currency` cookie (set by PublicController::changeCurrency()).
 * Without a cookie, the visitor's detected country picks its own currency
 * (when the admin has added it), else the admin's default currency is used.
 *
 * Exchange rates are "units per 1 USD" (see currency:update-rates).
 */
class CurrencySupport
{
    public const COOKIE = 'app_currency';

    /**
     * @var Currency|null
     */
    protected $currency;

    /**
     * @var Currency|null
     */
    protected $defaultCurrency;

    /**
     * @var Collection|null
     */
    protected $currencies;

    /**
     * Use this currency for the rest of the current request only.
     *
     * @param Currency $currency
     */
    public function setApplicationCurrency(Currency $currency)
    {
        $this->currency = $currency;
    }

    /**
     * @return Currency
     */
    public function getApplicationCurrency()
    {
        if ($this->currency) {
            return $this->currency;
        }

        $currency = $this->findByCode($this->cookieCode())
            ?: $this->findByCode($this->locationCode())
            ?: $this->getDefaultCurrency();

        return $this->currency = $currency;
    }

    /**
     * The admin's default currency (is_default), or the first one, or an
     * empty model when no currency exists at all.
     *
     * @return Currency
     */
    public function getDefaultCurrency()
    {
        if ($this->defaultCurrency) {
            return $this->defaultCurrency;
        }

        $currencies = $this->currencies();

        return $this->defaultCurrency = $currencies->firstWhere('is_default', 1)
            ?: $currencies->first()
            ?: new Currency();
    }

    /**
     * @param string|null $code
     * @return Currency|null
     */
    public function findByCode($code)
    {
        if (! $code) {
            return null;
        }

        $code = strtoupper($code);

        return $this->currencies()->first(function ($currency) use ($code) {
            return strtoupper($currency->title) === $code;
        });
    }

    /**
     * @return Collection
     */
    protected function currencies()
    {
        if ($this->currencies === null) {
            $this->currencies = collect(app(CurrencyInterface::class)->getAllCurrencies());
        }

        return $this->currencies;
    }

    /**
     * @return string|null
     */
    protected function cookieCode()
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        $code = request()->cookie(self::COOKIE);

        return is_string($code) ? $code : null;
    }

    /**
     * ISO currency of the visitor's detected country (IP or browser), only
     * when the location was genuinely resolved rather than the fallback.
     *
     * @return string|null
     */
    protected function locationCode()
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        try {
            $location = session('visitor_location');
        } catch (Throwable $exception) {
            return null;
        }

        if (! is_array($location) || ($location['source'] ?? 'default') === 'default') {
            return null;
        }

        $countryCode = strtoupper((string) ($location['country_code'] ?? ''));

        if (! preg_match('/^[A-Z]{2}$/', $countryCode) || ! class_exists(NumberFormatter::class)) {
            return null;
        }

        // ICU still answers some currency for a region it doesn't know
        // (e.g. XAG for "ZZ") - skip anything it can't name.
        $regionName = \Locale::getDisplayRegion('-' . $countryCode, 'en');

        if (! $regionName || $regionName === $countryCode || $regionName === 'Unknown Region') {
            return null;
        }

        $currencyCode = (new NumberFormatter('en_' . $countryCode, NumberFormatter::CURRENCY))
            ->getTextAttribute(NumberFormatter::CURRENCY_CODE);

        return $currencyCode && $currencyCode !== 'XXX' ? $currencyCode : null;
    }
}
