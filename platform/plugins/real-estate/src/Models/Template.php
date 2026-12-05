<?php

namespace Botble\RealEstate\Models;

use Botble\Base\Models\BaseModel;
use Botble\RealEstate\Supports\PropertyAttributes\DescriptionTemplate;

/**
 * A description template, linked by category_code to a property type
 * (FLAT...), a group (HOME / COMMERCIAL / PLOTS) or DEFAULT - see
 * DescriptionTemplate for lookup and placeholders. category_id is kept in
 * sync for the type codes only (legacy column).
 */
class Template extends BaseModel
{
    protected $table = 'description_template';

    protected $fillable = [
        'name',
        'detail',
        'type',
        'status',
        'category_code',
    ];

    protected static function booted()
    {
        static::saving(function (Template $template) {
            $template->category_id = $template->category_code
                ? Category::where('code', $template->category_code)->whereIn('code', \Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::codes())->value('id')
                : null;
        });
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** code => label for the admin picker / list: Default, groups, then types. */
    public static function codeChoices(): array
    {
        $names = Category::whereNotNull('code')->pluck('name', 'code');
        $choices = [];

        foreach (DescriptionTemplate::codes() as $code) {
            if ($code === DescriptionTemplate::DEFAULT_CODE) {
                $choices[$code] = 'Default (any type without its own template)';
            } elseif (array_key_exists($code, \Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::GROUPS)) {
                $choices[$code] = ($names[$code] ?? ucfirst(strtolower($code))) . ' (group fallback)';
            } else {
                $choices[$code] = '— ' . ($names[$code] ?? $code);
            }
        }

        return $choices;
    }
}
