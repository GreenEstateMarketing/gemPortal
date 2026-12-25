<?php

namespace Botble\RealEstate\Http\Requests\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Str;

/**
 * Agent accounts (admin Agents form) must use a company email address.
 */
class AgentEmailDomainRule implements Rule
{
    protected const REQUIRED_DOMAIN = 'gpls.co';

    public function passes($attribute, $value)
    {
        return Str::endsWith(Str::lower((string) $value), '@' . self::REQUIRED_DOMAIN);
    }

    public function message()
    {
        return 'The :attribute must be a @' . self::REQUIRED_DOMAIN . ' email address.';
    }
}
