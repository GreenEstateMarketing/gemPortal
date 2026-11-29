<?php

namespace Botble\RealEstate\Services;

use Botble\RealEstate\Repositories\Eloquent\CurrencyRepository;
use Botble\RealEstate\Repositories\Interfaces\CurrencyInterface;
use Exception;

class StoreCurrenciesService
{
    /**
     * @var CurrencyRepository
     */
    protected $currencyRepository;

    /**
     * StoreCurrenciesService constructor.
     * @param CurrencyInterface $currency
     */
    public function __construct(CurrencyInterface $currency)
    {
        $this->currencyRepository = $currency;
    }

    /**
     * @param array $currencies
     * @param array $deletedCurrencies
     * @throws Exception
     */
    public function execute(array $currencies, array $deletedCurrencies)
    {
        if ($deletedCurrencies) {
            $this->currencyRepository->deleteBy([
                ['id', 'IN', $deletedCurrencies],
            ]);
        }

        foreach ($currencies as $item) {
            // Titles are ISO codes and rates are per 1 USD (see currency:update-rates).
            if (isset($item['title']) && is_string($item['title'])) {
                $item['title'] = strtoupper(trim($item['title']));

                if ($item['title'] === 'USD') {
                    $item['exchange_rate'] = 1;
                }
            }

            $currency = $this->currencyRepository->findById($item['id']);

            // This inline editor has no flag picker; a row that has no flag
            // yet gets the flag of its code's country part (PKR -> pk) so none
            // is left without one. An admin-chosen flag is never replaced.
            if (empty($item['flag']) && (! $currency || ! $currency->flag) && ! empty($item['title'])) {
                $guess = strtolower(substr($item['title'], 0, 2));

                if (isset(currency_flag_choices()[$guess])) {
                    $item['flag'] = $guess;
                }
            }
            if (!$currency) {
                $this->currencyRepository->create($item);
            } else {
                $currency->fill($item);
                $this->currencyRepository->createOrUpdate($currency);
            }
        }
    }
}
