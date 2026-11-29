<?php

namespace Botble\RealEstate\Http\Requests;

use Botble\Support\Http\Requests\Request;
use Illuminate\Support\Arr;
use Route;
use Illuminate\Validation\Rule;

class CurrencyRequest extends Request
{

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    /**
     * Titles are ISO codes (the hourly rate sync matches on them) and rates
     * are per 1 USD, so USD itself is always 1.
     */
    protected function prepareForValidation()
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => strtoupper(trim($this->input('title')))]);
        }

        if ($this->input('title') === 'USD') {
            $this->merge(['exchange_rate' => 1]);
        }
    }

    public function rules()
    {
        $currencyId = $this->route('currency');

        $rules = [
            'title'  => [
                'required',
                'string',
                'regex:/^[A-Z]{3}$/',
                Rule::unique('re_currencies')->ignore($currencyId),
            ],
            'exchange_rate' => 'required|numeric|gt:0',
            'show_in_price_tooltip' => 'nullable|boolean',
            'flag'   => ['required', 'string', Rule::in(array_keys(currency_flag_choices()))],
            'symbol' => [
                'required',
                'string',
                'max:30',
                Rule::unique('re_currencies')->ignore($currencyId),
            ],
            'order'  => 'integer|min:0',
        ];

        return $rules;
    }
}