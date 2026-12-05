<?php

namespace Botble\RealEstate\Http\Requests;

use Botble\RealEstate\Supports\PropertyAttributes\DescriptionTemplate;
use Botble\Support\Http\Requests\Request;
use Illuminate\Validation\Rule;

class TemplateRequest extends Request
{
    public function rules()
    {
        return [
            'name' => 'required',
            'detail' => [
                'required',
                function ($attribute, $value, $fail) {
                    $unknown = DescriptionTemplate::unknownTokens((string) $value);

                    if ($unknown) {
                        $fail('Unknown placeholder(s): {' . implode('}, {', $unknown) . '}. See DESCRIPTION_TEMPLATE_PLACEHOLDERS.md for the full list.');
                    }
                },
            ],
            'type' => 'required',
            'status' => 'required',
            'category_code' => [
                'required',
                Rule::in(DescriptionTemplate::codes()),
                Rule::unique('description_template', 'category_code')->ignore($this->route('template')),
            ],
        ];
    }

    public function messages()
    {
        return [
            'category_code.unique' => 'A template already exists for this property type.',
        ];
    }
}
