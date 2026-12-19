<?php

namespace Botble\RealEstate\Models;

use Botble\Base\Models\BaseModel;
use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;

class CategoryDocument extends BaseModel
{
    protected $table = 'category_documents';

    protected $fillable = [
        'category_id',
        'document_id',
        'required',
        'heading',
        'sub_heading',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    // Define the relationship to Document
    public function document()
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /**
     * Categories documents can be attached to: only the fixed property types
     * (SCRUM-116), as category id => "Group › Type", in display order.
     */
    public static function categoryChoices(): array
    {
        $categories = Category::whereNotNull('code')->get(['id', 'name', 'code'])->keyBy('code');
        $choices = [];

        foreach (TypeSchemas::GROUPS as $group => $types) {
            $groupName = optional($categories->get($group))->name ?: ucfirst(strtolower($group));

            foreach ($types as $code) {
                if ($category = $categories->get($code)) {
                    $choices[$category->id] = $groupName . ' › ' . $category->name;
                }
            }
        }

        return $choices;
    }
}
