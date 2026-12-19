<?php

namespace Botble\RealEstate\Http\Requests;

use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;

/**
 * SCRUM-119 - Step 1 "Property Information": the old Basics & Price and
 * Location & Details steps in one. The location is typed in (details.loc_*)
 * instead of picked from country/state/city/area dropdowns; the map pin is
 * still required (agent coverage is matched on it).
 *
 * The details schema comes from the category being submitted, not the one
 * saved on the property, since both are chosen on this same step.
 */
class PropertyWizardInformationStepRequest extends PropertyWizardBasicsStepRequest
{
    public function rules(): array
    {
        $code = $this->detailsCode();

        return parent::rules() + [
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'facilities' => 'nullable|array',
            'facilities.*.id' => 'nullable|integer',
            'facilities.*.distance' => 'nullable|string|max:191',
        ] + array_merge(PropertySchema::rules($code, PropertySchema::STEP_INFORMATION), [
            'details.loc_country' => 'required|string|max:100',
            'details.loc_city' => 'required|string|max:100',
        ]);
    }

    public function attributes(): array
    {
        return PropertySchema::validationAttributes($this->detailsCode(), PropertySchema::STEP_INFORMATION) + [
            'square' => __('Area'),
            'price' => __('Demand Price'),
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => __('Please set the location on the map.'),
            'longitude.required' => __('Please set the location on the map.'),
        ];
    }

    public function detailsCode(): ?string
    {
        $categoryId = $this->input('category_id');

        return $categoryId ? PropertySchema::codeFor(Category::find($categoryId)) : null;
    }
}
