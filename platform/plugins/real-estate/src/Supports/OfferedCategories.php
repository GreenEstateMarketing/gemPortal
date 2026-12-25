<?php

namespace Botble\RealEstate\Supports;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;
use Illuminate\Support\Facades\Cache;

/**
 * The property categories the site offers (SCRUM-122 clean-up): the top-level
 * groups in TypeSchemas::WIZARD_GROUPS and, under them, the sub-categories in
 * TypeSchemas::WIZARD_CODES - the same set the Submit Ad wizard offers.
 *
 * Every public category list (Wanted, home "Search By Property Type", the
 * hero search, /properties filters, footer, agent specialties) reads it from
 * here, so a new category shows up everywhere once its code is added there.
 *
 * Cached in English and translated for the visitor's locale after reading.
 */
class OfferedCategories
{
    public const CACHE_KEY = 'offered_category_tree_v1';

    /**
     * Groups with their sub-categories, in admin order:
     * [{id, name, code, for_sale, for_rent, children: [{...}]}].
     *
     * @return array<int, object>
     */
    public static function tree(bool $translate = true): array
    {
        $tree = Cache::remember(self::CACHE_KEY, now()->addDay(), fn () => db_untranslated(fn () => self::build()));

        if (! $translate) {
            return $tree;
        }

        $translateNode = function ($node) {
            $node = clone $node;
            $node->name = db_trans($node->name);

            return $node;
        };

        return array_map(function ($parent) use ($translateNode) {
            $parent = $translateNode($parent);
            $parent->children = array_map($translateNode, $parent->children);

            return $parent;
        }, $tree);
    }

    /**
     * Groups and sub-categories as one list, in tree order (each group right
     * before its sub-categories). `parent_id` is 0 for a group.
     *
     * @return array<int, object>
     */
    public static function flat(bool $translate = true): array
    {
        $flat = [];

        foreach (self::tree($translate) as $parent) {
            $group = clone $parent;
            unset($group->children);
            $flat[] = $group;

            foreach ($parent->children as $child) {
                $flat[] = $child;
            }
        }

        return $flat;
    }

    /** @return array<int, int> every offered category id (groups and sub-categories) */
    public static function ids(): array
    {
        $ids = [];

        foreach (self::tree(false) as $parent) {
            $ids[] = $parent->id;

            foreach ($parent->children as $child) {
                $ids[] = $child->id;
            }
        }

        return $ids;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<int, object> */
    protected static function build(): array
    {
        $categories = Category::query()
            ->where('status', BaseStatusEnum::PUBLISHED)
            ->whereIn('code', array_merge(TypeSchemas::WIZARD_GROUPS, TypeSchemas::WIZARD_CODES))
            ->orderBy('order')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'parent_id', 'for_sale', 'for_rent']);

        $node = fn ($category) => (object) [
            'id' => (int) $category->id,
            'name' => (string) $category->getAttributes()['name'],
            'code' => $category->code,
            'parent_id' => (int) $category->parent_id,
            'for_sale' => (bool) $category->for_sale,
            'for_rent' => (bool) $category->for_rent,
            'children' => [],
        ];

        $tree = [];

        foreach ($categories as $category) {
            if ((int) $category->parent_id === 0 && in_array($category->code, TypeSchemas::WIZARD_GROUPS, true)) {
                $tree[$category->id] = $node($category);
            }
        }

        foreach ($categories as $category) {
            if (isset($tree[$category->parent_id]) && in_array($category->code, TypeSchemas::WIZARD_CODES, true)) {
                $child = $node($category);
                unset($child->children);
                $tree[$category->parent_id]->children[] = $child;
            }
        }

        return array_values($tree);
    }
}
