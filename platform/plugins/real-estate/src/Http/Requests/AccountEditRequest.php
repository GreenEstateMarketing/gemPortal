<?php

namespace Botble\RealEstate\Http\Requests;

use Botble\Support\Http\Requests\Request;
use Botble\RealEstate\Http\Requests\Rules\ImageDimension;
use Botble\RealEstate\Http\Requests\Rules\AgentAreaRule;
use Botble\RealEstate\Http\Requests\Rules\AgentEmailDomainRule;

class AccountEditRequest extends Request
{

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [
            'first_name' => 'required|max:120|min:2',
            'last_name'  => 'required|max:120|min:2',
            'username'   => 'required|max:60|min:2|unique:re_accounts,username,' . $this->route('account'),
            'email'      => ['required', 'max:60', 'min:6', 'email', 'unique:re_accounts,email,' . $this->route('account'), new AgentEmailDomainRule],
            'phone' => ['required', 'regex:/^\+?[1-9][0-9]{7,14}$/'],
            'cnic' => ['required', 'regex:/^\d{5}-\d{7}-\d{1}$/', 'unique:re_accounts,cnic,' . $this->route('account')],
            'description' => ['required', 'max:300'],
            'image_path' => [new ImageDimension(5000, 5000)],
            'image_position' => ['nullable', 'string', 'regex:' . \Botble\RealEstate\Models\Account::IMAGE_POSITION_PATTERN],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'city_area_id' => ['required', 'array'],
            'city_area_id.*' => 'string|max:256',
            'years_of_experience' => 'nullable|integer|min:0|max:25',
            'languages' => 'nullable|array',
            'languages.*' => 'integer|exists:re_spoken_languages,id',
            'specialties' => 'nullable|array',
            'specialties.*' => 'integer|exists:re_categories,id',
        ];

        if ($this->input('is_change_password') == 1) {
            $rules['password'] = 'required|min:6|confirmed';
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'phone.regex' => 'The phone number format is invalid. It must be a valid international number, e.g., +1234567890.',
            'cnic.regex' => 'The CNIC format is invalid. It must be in the format 11111-1111111-1.',
            'cnic.unique' => 'This CNIC is already registered to another account.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $hasPolygon = AgentAreaRule::hasPolygon($this->input('agent_area'))
                || AgentAreaRule::hasPolygon($this->input('agent_area_edit'));

            if (!$hasPolygon) {
                $validator->errors()->add(
                    'agent_area',
                    'This agent has no coverage area yet. Please draw the agent\'s coverage area on the map.'
                );
            }
        });
    }
}
