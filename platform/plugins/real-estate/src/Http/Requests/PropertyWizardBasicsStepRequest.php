<?php

namespace Botble\RealEstate\Http\Requests;

use Botble\RealEstate\Models\Category;
use Botble\Support\Http\Requests\Request;
use Illuminate\Validation\Rule;

class PropertyWizardBasicsStepRequest extends Request
{
    public function rules(): array
    {
        return [
            // SCRUM-119 - no Ad Title input any more; composed from the location.
            'name' => 'nullable|string|max:255',
            'type' => ['required', Rule::in(['sale', 'rent'])],
            'category_id' => [
                'required',
                'not_in:0',
                Rule::exists('re_categories', 'id')->where(function ($query) {
                    $query->where($this->input('type') === 'rent' ? 'for_rent' : 'for_sale', true);
                    // Retired (draft) categories can't be chosen any more (SCRUM-116).
                    $query->where('status', 'published');
                }),
            ],
            // Only the Commercial > Industrial category needs this - matched by
            // its stable code (SCRUM-116), not its name or environment-specific id.
            'industry_type' => [
                'nullable',
                'string',
                'max:191',
                Rule::requiredIf(function () {
                    $category = Category::find($this->input('category_id'));

                    return $category && $category->code === 'INDUSTRIAL';
                }),
            ],
            'project_id' => 'nullable',
            'description' => 'nullable|string',
            'description_edited' => 'nullable|boolean',
            'price' => 'required|numeric|min:0|max:999999999999999',
            'currency_id' => 'nullable',
            'price_unit' => 'nullable|string|max:120',
            'square' => 'required|numeric|min:0|max:99999999',
            'area_units' => ['required', Rule::in(['ft2', 'm2', 'marla', 'yards', 'kanal'])],
            'number_bedroom' => 'nullable|numeric|min:0|max:10000',
            'number_bathroom' => 'nullable|numeric|min:0|max:10000',
            'number_floor' => 'nullable|numeric|min:0|max:10000',
            'built_in' => 'nullable|string|max:191',
        ];
    }
}
