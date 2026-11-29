<?php

namespace Botble\RealEstate\Forms;

use Botble\Base\Forms\FormAbstract;
use Botble\RealEstate\Http\Requests\CurrencyRequest;
use Botble\RealEstate\Models\Currency;
use Assets;

class CurrencyForm extends FormAbstract
{

    public function __construct()
    {
        parent::__construct();
    }

    public function buildForm()
    {
        Assets::addScripts(['input-mask']);

        $this
            ->setupModel(new Currency)
            ->setValidatorClass(CurrencyRequest::class)
            ->withCustomFields()
            ->add('title', 'text', [
                'label' => trans('core/base::forms.name'),
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'placeholder' => 'PKR',
                    'data-counter' => 3,
                ],
                'help_block' => [
                    'text' => trans('plugins/real-estate::currency.code_helper'),
                ],
            ])
            ->add('flag', 'customSelect', [
                'label' => trans('plugins/real-estate::currency.flag'),
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'class' => 'form-control select-search-full',
                ],
                // Botble's bundled country flags (same set the language
                // switcher uses) - shown as a small icon in the site
                // header's currency picker.
                'choices' => ['' => trans('plugins/real-estate::currency.select_flag')] + currency_flag_choices(),
                'help_block' => [
                    'text' => trans('plugins/real-estate::currency.flag_helper'),
                ],
            ])
            ->add('symbol', 'text', [
                'label' => trans('plugins/real-estate::currency.symbol'),
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'placeholder' => trans('plugins/real-estate::currency.symbol'),
                    'data-counter' => 120,
                ],
            ])
            ->add('is_prefix_symbol', 'onOff', [
                'label' => trans('plugins/real-estate::currency.is_prefix_symbol'),
                'label_attr' => ['class' => 'control-label'],
                'default_value' => false
            ])
            ->add('decimals', 'number', [
                'label' => trans('plugins/real-estate::currency.decimals'),
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'placeholder' => trans('plugins/real-estate::currency.decimals'),
                    'data-counter' => 120,
                ],
            ])
            ->add('is_default', 'onOff', [
                'label' => trans('plugins/real-estate::currency.is_default'),
                'label_attr' => ['class' => 'control-label'],
                'default_value' => false
            ])
            ->add('show_in_price_tooltip', 'onOff', [
                'label' => trans('plugins/real-estate::currency.show_in_price_tooltip'),
                'label_attr' => ['class' => 'control-label'],
                'default_value' => false,
                'help_block' => [
                    'text' => trans('plugins/real-estate::currency.show_in_price_tooltip_helper'),
                ],
            ])
            ->add('exchange_rate', 'number', [
                'label' => trans('plugins/real-estate::currency.exchange_rate'),
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'placeholder' => trans('plugins/real-estate::currency.exchange_rate'),
                    'step' => 'any',
                    'min' => 0,
                ],
                'help_block' => [
                    'text' => trans('plugins/real-estate::currency.exchange_rate_helper'),
                ],
            ]);
    }
}