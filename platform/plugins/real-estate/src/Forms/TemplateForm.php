<?php

namespace Botble\RealEstate\Forms;

use Assets;
use Botble\Base\Forms\FormAbstract;
use Botble\RealEstate\Http\Requests\TemplateRequest;
use Botble\RealEstate\Models\Template;
use Botble\RealEstate\Repositories\Interfaces\TemplateInterface;

class TemplateForm extends FormAbstract
{
    protected $templateRepo;

    public function __construct(TemplateInterface $templateRepo)
    {
        parent::__construct();
        $this->templateRepo = $templateRepo;
    }

    public function buildForm()
    {
        $statuses = [
            '1' => 'Published',
            '0' => 'Not Published'
        ];

        $types = [
            'Property' => 'Property'
        ];

        $categories = Template::codeChoices();

        Assets::addScripts(['input-mask']);

        $this
            ->setupModel(new Template())
            ->setValidatorClass(TemplateRequest::class)
            ->withCustomFields()
            ->add('name', 'text', [
                'label' => trans('core/base::forms.name'),
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'placeholder' => trans('core/base::forms.name_placeholder'),
                    'data-counter' => 120,
                ],
            ])->add('detail', 'textarea', [
                'label' => 'Detail',
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'rows' => 6,
                    'placeholder' => 'e.g. {category} for {listing_type}[ in {city_area}, {city}]. [It has {bedrooms} bedrooms.]'
                ],
                'help_block' => [
                    'text' => 'Placeholders: {title} {category} {listing_type} {price} {area} {bedrooms} {bathrooms} {floors} {built_in} {industry_type} {city} {city_area} {address}, plus any property detail field such as {furnishing}, {parking_spaces}, {corner_plot}. '
                        . 'Wrap text in [ ] to drop it when a placeholder inside is empty, e.g. [It has {parking_spaces} parking spaces.] '
                        . 'Full list: DESCRIPTION_TEMPLATE_PLACEHOLDERS.md in the project root.',
                ],
            ])->add('type', 'customSelect', [
                'label' => 'Type',
                'label_attr' => ['class' => 'control-label required'],
                'wrapper' => [
                    'class' => 'form-group col-md-4',
                ],
                'attr' => [
                    'class' => 'form-control select-full',
                ],
                'choices' => $types,
            ])->add('status', 'customSelect', [
                'label' => 'Status',
                'label_attr' => ['class' => 'control-label required'],
                'wrapper' => [
                    'class' => 'form-group col-md-4',
                ],
                'attr' => [
                    'class' => 'form-control select-full',
                ],
                'choices' => $statuses,
            ])->add('category_code', 'customSelect', [
                'label' => 'Property type',
                'label_attr' => ['class' => 'control-label required'],
                'wrapper' => [
                    'class' => 'form-group col-md-4',
                ],
                'attr' => [
                    'class' => 'form-control select-full',
                ],
                'choices' => $categories,
            ]);
    }
}