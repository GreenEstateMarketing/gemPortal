<?php

namespace Botble\RealEstate\Http\Requests;

use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;
use Botble\Support\Http\Requests\Request;

class PropertyWizardLocationStepRequest extends Request
{
    public function rules(): array
    {
        return [
            'country_id' => 'required|not_in:0',
            'state_id' => 'required|not_in:0',
            'city_id' => 'required|not_in:0',
            'city_area_id' => 'required|not_in:0',
            'location' => 'required|string|max:255',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'facilities' => 'nullable|array',
            'facilities.*.id' => 'nullable|integer',
            'facilities.*.distance' => 'nullable|string|max:191',
        ] + PropertySchema::rules($this->detailsCode());
    }

    public function attributes(): array
    {
        return PropertySchema::validationAttributes($this->detailsCode());
    }

    /** SCRUM-116 - the detail-attribute set is chosen by the property's (Step 1) category. */
    protected function detailsCode(): ?string
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            $property = $property ? Property::find($property) : null;
        }

        return $property ? PropertySchema::codeForProperty($property) : null;
    }

    public function messages(): array
    {
        return [
            'city_id.not_in' => 'Choose city from list',
            'city_area_id.not_in' => 'Choose city area from list',
            'state_id.required' => 'Please select a state.',
            'state_id.not_in' => 'Please select a state.',
        ];
    }
}
