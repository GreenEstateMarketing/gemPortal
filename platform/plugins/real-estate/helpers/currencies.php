<?php

use Botble\RealEstate\Facades\CurrencyFacade;
use Botble\RealEstate\Repositories\Interfaces\CurrencyInterface;
use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Supports\CurrencySupport;
use Illuminate\Support\Collection;

if (!function_exists('resolve_currency')) {
    /**
     * Currency model from a model, an id, or null (null = admin default).
     *
     * @param Currency|int|null $currency
     * @return Currency
     */
    function resolve_currency($currency = null)
    {
        if ($currency instanceof Currency) {
            return $currency;
        }

        if ($currency) {
            $found = collect(get_all_currencies())->firstWhere('id', (int) $currency);

            if ($found) {
                return $found;
            }
        }

        return cms_currency()->getDefaultCurrency();
    }
}

if (!function_exists('convert_price')) {
    /**
     * Convert an amount between currencies. Rates are units per 1 USD, so
     * amount / from_rate gives USD and * to_rate gives the target currency.
     *
     * @param float|int|string|null $price
     * @param Currency|int|null $from The amount's own currency (null = admin default)
     * @param Currency|int|null $to Target currency (null = visitor's currency)
     * @return float|int|string|null
     */
    function convert_price($price, $from = null, $to = null)
    {
        if (!is_numeric($price)) {
            return $price;
        }

        $from = resolve_currency($from);
        $to = $to ? resolve_currency($to) : get_application_currency();

        if (!$from->id || !$to->id || $from->id == $to->id || $from->exchange_rate <= 0 || $to->exchange_rate <= 0) {
            return $price;
        }

        return $price / $from->exchange_rate * $to->exchange_rate;
    }
}

if (!function_exists('format_price')) {
    /**
     * @param int $price
     * @param Currency|int|null $currency The price's own currency (null = admin default)
     * @param bool $withoutCurrency
     * @param bool $useSymbol
     * @param bool $convert Show in the visitor's currency (false = keep the price's own currency)
     * @return string
     */
    function format_price($price, $currency = null, $withoutCurrency = false, $useSymbol = true, $convert = true): string
    {
        $currency = resolve_currency($currency);

        if (!$currency->id) {
            return human_price_text($price, null);
        }

        if ($convert) {
            $target = get_application_currency();

            if ($target->id && $target->id != $currency->id) {
                $price = convert_price($price, $currency, $target);
                $currency = $target;
            }
        }

        if ($useSymbol && $currency->is_prefix_symbol) {
            return $currency->symbol . human_price_text($price, $currency);
        }

        if ($withoutCurrency) {
            return human_price_text($price, $currency);
        }

        return human_price_text($price, $currency, ($useSymbol ? $currency->symbol : $currency->title));
    }
}

if (!function_exists('human_price_text')) {
    /**
     * @param int $price
     * @param Currency|null $currency
     * @param string $priceUnit
     * @return string
     */
    function human_price_text($price, $currency, $priceUnit = ''): string
    {
        $numberAfterDot = ($currency instanceof Currency) ? $currency->decimals : 0;

        if (setting('real_estate_convert_money_to_text_enabled', config('plugins.real-estate.real-estate.display_big_money_in_million_billion'))) {
            if ($price >= 1000000 && $price < 1000000000) {
                $price = round($price / 1000000, 2);
                $numberAfterDot = 2;
                $priceUnit = __('million') . ' ' . $priceUnit;
            } elseif ($price >= 1000000000) {
                $price = round($price / 1000000000, 2);
                $numberAfterDot = 2;
                $priceUnit = __('billion') . ' ' . $priceUnit;
            }
        }

        if (is_numeric($price)) {
            $price = preg_replace('/[^0-9,.]/s', '', $price);
        }

        $price = number_format($price, $numberAfterDot, setting('real_estate_decimal_separator', '.'), setting('real_estate_thousands_separator', ','));

        return $price . ($priceUnit ? ' ' . $priceUnit : '');
    }
}

if (!function_exists('get_current_exchange_rate')) {
    /**
     * Units of the currency per 1 USD.
     *
     * @param Currency|int|null $currency null = visitor's currency
     * @return float
     */
    function get_current_exchange_rate($currency = null)
    {
        $currency = $currency ? resolve_currency($currency) : get_application_currency();

        return $currency->exchange_rate > 0 ? (float) $currency->exchange_rate : 1;
    }
}

if (!function_exists('currency_flag_choices')) {
    /**
     * Flags an admin can pick for a currency: Botble's bundled country flag
     * set (BASE_LANGUAGE_FLAG_PATH), key => country name, sorted by name.
     *
     * @return array
     */
    function currency_flag_choices(): array
    {
        static $choices;

        if ($choices === null) {
            $choices = \Botble\Base\Supports\Language::getListLanguageFlags();
            asort($choices);
        }

        return $choices;
    }
}

if (!function_exists('currency_flag')) {
    /**
     * The currency's flag key (e.g. "pk"), falling back to its ISO code's
     * country part (PKR -> pk) when none is stored, or null.
     *
     * @param Currency|null $currency
     * @return string|null
     */
    function currency_flag($currency): ?string
    {
        if (!$currency) {
            return null;
        }

        $choices = currency_flag_choices();

        if ($currency->flag && isset($choices[$currency->flag])) {
            return $currency->flag;
        }

        $guess = strtolower(substr((string) $currency->title, 0, 2));

        return isset($choices[$guess]) ? $guess : null;
    }
}

if (!function_exists('currency_flag_url')) {
    /**
     * @param Currency|null $currency
     * @return string|null
     */
    function currency_flag_url($currency): ?string
    {
        $flag = currency_flag($currency);

        return $flag ? asset(BASE_LANGUAGE_FLAG_PATH . $flag . '.svg') : null;
    }
}

if (!function_exists('price_alternatives')) {
    /**
     * The price in every currency the admin marked "Show in price tooltip",
     * except the one the visitor is browsing in. Feeds the hover tooltip on
     * property prices (data-price-alt, see price-tooltip.js).
     *
     * @param float|int|string|null $price
     * @param Currency|int|null $currency The price's own currency (null = admin default)
     * @param string $suffix Appended to each amount, e.g. " / month"
     * @return array[] [['code' => 'USD', 'flag' => url|null, 'price' => '$1,234'], ...]
     */
    function price_alternatives($price, $currency = null, string $suffix = ''): array
    {
        if (!is_numeric($price) || $price <= 0) {
            return [];
        }

        $from = resolve_currency($currency);
        $visitorCurrencyId = get_application_currency_id();
        $rows = [];

        foreach (get_all_currencies() as $target) {
            if (!$target->show_in_price_tooltip || $target->id == $visitorCurrencyId || $target->exchange_rate <= 0) {
                continue;
            }

            $rows[] = [
                'code'  => $target->title,
                'flag'  => currency_flag_url($target),
                'price' => trim(format_price(convert_price($price, $from, $target), $target, false, true, false)) . $suffix,
            ];
        }

        return $rows;
    }
}

if (!function_exists('price_tooltip_attributes')) {
    /**
     * HTML attributes that give a price element its "other currencies"
     * tooltip, or an empty string when there is nothing to show.
     *
     * @param float|int|string|null $price
     * @param Currency|int|null $currency
     * @param string $suffix
     * @return string Safe to print with {!! !!}
     */
    function price_tooltip_attributes($price, $currency = null, string $suffix = ''): string
    {
        $rows = price_alternatives($price, $currency, $suffix);

        if (!$rows) {
            return '';
        }

        return 'data-price-alt="' . e(json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '" tabindex="0"';
    }
}

if (!function_exists('cms_currency')) {
    /**
     * @return CurrencySupport
     */
    function cms_currency()
    {
        return CurrencyFacade::getFacadeRoot();
    }
}

if (!function_exists('get_all_currencies')) {
    /**
     * @return Collection
     */
    function get_all_currencies()
    {
        return app(CurrencyInterface::class)->getAllCurrencies();
    }
}

if (!function_exists('get_application_currency')) {
    /**
     * @return Currency|null
     */
    function get_application_currency()
    {
        return cms_currency()->getApplicationCurrency();
    }
}

if (!function_exists('get_application_currency_id')) {
    /**
     * @return int|null
     */
    function get_application_currency_id()
    {
        $currency = cms_currency()->getApplicationCurrency();

        return $currency ? $currency->id : null;
    }
}
