<?php

namespace Botble\RealEstate\Supports\PropertyAttributes;

use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Models\Template;
use Illuminate\Support\Facades\App;

/**
 * Description templates (admin "Description Templates") - picking the right
 * template for a property and filling in its placeholders.
 *
 * Syntax (see DESCRIPTION_TEMPLATE_PLACEHOLDERS.md at the project root):
 *  - {token}        replaced by the property's value, e.g. {bedrooms}, {area},
 *                   {furnishing}. Empty when the property has no value.
 *  - [ ... ]        optional segment: removed entirely when any {token} in it
 *                   is empty, e.g. "[It has {parking_spaces} parking spaces.]"
 *  - $a ... $g      legacy placeholders, still understood (see LEGACY).
 *
 * Templates are linked by category code and looked up with a fallback:
 * the property's own type (e.g. FLAT) -> its group (HOME) -> DEFAULT.
 */
class DescriptionTemplate
{
    public const DEFAULT_CODE = 'DEFAULT';

    /** Legacy placeholder => named token. "$c $e" (value + unit) must be replaced first. */
    public const LEGACY = [
        '$c $e' => '{area}',
        '$a' => '{bedrooms}',
        '$b' => '{bathrooms}',
        '$c' => '{area}',
        '$d' => '{listing_type}',
        '$e' => '',
        '$f' => '{category}',
        '$g' => '{floors}',
    ];

    /** Core tokens: token => [meaning, example]. Detail-field tokens are added from the registry. */
    public const CORE = [
        'title' => ['Ad title', '10 Marla Double Storey House'],
        'category' => ['Property type (category name)', 'House'],
        'listing_type' => ['Listing type: "sale" or "rent"', 'sale'],
        'price' => ['Price with currency', 'Rs 52,000,000'],
        'area' => ['Area with unit (Step 1)', '10 marla'],
        'bedrooms' => ['Number of bedrooms', '5'],
        'bathrooms' => ['Number of bathrooms / washrooms', '6'],
        'floors' => ['Number of floors', '2'],
        'built_in' => ['Construction year', '2015'],
        'industry_type' => ['Industry type (Industrial only)', 'Logistics & Supply Chain'],
        'city' => ['City', 'Islamabad'],
        'city_area' => ['City area / locality', 'E-11'],
        'address' => ['Full address (Step 2)', 'E-11, Islamabad, Pakistan'],
    ];

    /**
     * Every token a template may use: token => ['label' => ..., 'type' => core|<attribute type>].
     */
    public static function placeholders(): array
    {
        $tokens = [];

        foreach (self::CORE as $key => [$label]) {
            $tokens[$key] = ['label' => $label, 'type' => 'core'];
        }

        foreach (AttributeRegistry::all() as $key => $definition) {
            if ($definition['type'] !== 'column' && ! isset($tokens[$key])) {
                $tokens[$key] = ['label' => $definition['label'], 'type' => $definition['type']];
            }
        }

        return $tokens;
    }

    /** Tokens used in $text that aren't known placeholders. */
    public static function unknownTokens(string $text): array
    {
        preg_match_all('/\{([a-z0-9_]+)\}/i', $text, $matches);

        return array_values(array_diff(array_unique($matches[1]), array_keys(self::placeholders())));
    }

    /** Codes a template can be linked to: DEFAULT, the 3 groups and the 11 types. */
    public static function codes(): array
    {
        return array_merge([self::DEFAULT_CODE], array_keys(TypeSchemas::GROUPS), TypeSchemas::codes());
    }

    /** Group code (HOME / COMMERCIAL / PLOTS) a type code belongs to. */
    public static function groupOf(?string $code): ?string
    {
        foreach (TypeSchemas::GROUPS as $group => $types) {
            if ($code === $group || in_array($code, $types, true)) {
                return $group;
            }
        }

        return null;
    }

    /** Published template for a category: own code -> group -> DEFAULT. */
    public static function resolve(?Category $category): ?Template
    {
        $code = $category ? $category->code : null;

        // A retired category (no code) still falls back to its parent's group.
        if (! $code && $category && (int) $category->parent_id) {
            $code = optional(Category::find($category->parent_id))->code;
        }

        $candidates = array_values(array_unique(array_filter([$code, self::groupOf($code), self::DEFAULT_CODE])));

        $templates = Template::query()
            ->where('status', 1)
            ->whereIn('category_code', $candidates)
            ->get()
            ->keyBy('category_code');

        foreach ($candidates as $candidate) {
            if ($templates->has($candidate)) {
                return $templates->get($candidate);
            }
        }

        return null;
    }

    /** Description for a property from its category's template ('' when there's no template). */
    public static function generate(Property $property): string
    {
        $template = self::resolve($property->category_id ? $property->category : null);

        return $template ? self::render($property, (string) $template->detail) : '';
    }

    /**
     * Fill a template's placeholders from a property. Always rendered in
     * English - the stored description is machine-translated for Urdu
     * visitors like any other description.
     */
    public static function render(Property $property, string $text): string
    {
        $locale = App::getLocale();
        App::setLocale('en');

        try {
            $text = strtr($text, ['$c $e' => self::LEGACY['$c $e']]);
            $text = strtr($text, array_diff_key(self::LEGACY, ['$c $e' => true]));

            $values = [];
            $value = function (string $token) use ($property, &$values) {
                return $values[$token] ??= self::value($property, $token);
            };

            // Optional segments: dropped when any token inside is empty.
            $text = preg_replace_callback('/\[([^\[\]]*)\]/', function ($match) use ($value) {
                preg_match_all('/\{([a-z0-9_]+)\}/i', $match[1], $tokens);

                foreach ($tokens[1] as $token) {
                    if ($value($token) === '') {
                        return '';
                    }
                }

                return $match[1];
            }, $text);

            $text = preg_replace_callback('/\{([a-z0-9_]+)\}/i', fn ($match) => $value($match[1]), $text);
        } finally {
            App::setLocale($locale);
        }

        // Tidy up after removed values: doubled spaces, spaces before punctuation.
        $text = preg_replace('/[ \t]{2,}/', ' ', $text);
        $text = preg_replace('/ +([.,;:!?])/', '$1', $text);

        return trim($text);
    }

    /** One token's value for a property, '' when empty/unknown. */
    public static function value(Property $property, string $token): string
    {
        $count = fn ($n) => (int) $n > 0 ? (string) (int) $n : '';

        switch ($token) {
            case 'title':
                return (string) ($property->getAttributes()['name'] ?? '');
            case 'category':
                return $property->category_id ? (string) ($property->category->getAttributes()['name'] ?? '') : '';
            case 'listing_type':
                $type = (string) ($property->getAttributes()['type'] ?? '');

                return in_array($type, ['sale', 'rent'], true) ? $type : '';
            case 'price':
                return (float) $property->price > 0
                    ? format_price($property->price, $property->currency, false, true, false)
                    : '';
            case 'area':
                return (float) $property->square > 0 ? PropertySchema::formatArea((float) $property->square) : '';
            case 'bedrooms':
                return $count($property->number_bedroom);
            case 'bathrooms':
                return $count($property->number_bathroom);
            case 'floors':
                // SCRUM-122 / SCRUM-123 - the House and Commercial forms type
                // their floors ("B+G+1").
                $typedDetails = $property->details ?: [];
                $typedFloors = trim((string) ($typedDetails['house_floors'] ?? $typedDetails['total_floors'] ?? ''));

                return $typedFloors !== '' ? $typedFloors : $count($property->number_floor);
            case 'built_in':
                return (string) $property->built_in;
            case 'industry_type':
                return (string) $property->industry_type;
            // SCRUM-119 - the location is typed in now; the matched city (if
            // any) still wins so spelling stays consistent across listings.
            case 'city':
                return $property->city_id && $property->city
                    ? (string) $property->city->name
                    : (string) (($property->details ?: [])['loc_city'] ?? '');
            case 'city_area':
                if ($property->city_area_id && $property->cityArea) {
                    return (string) $property->cityArea->city_area_name;
                }
                $details = $property->details ?: [];

                return (string) ($details['loc_sector'] ?? $details['loc_project'] ?? '');
            case 'address':
                return (string) $property->location;
        }

        $definition = AttributeRegistry::get($token);
        $details = $property->details ?: [];

        if (! $definition || $definition['type'] === 'column' || ! array_key_exists($token, $details)) {
            return '';
        }

        switch ($definition['type']) {
            case 'bool':
                // Reads naturally in a sentence: "[Comes with {cctv}.]" -> "Comes with CCTV Cameras."
                return $details[$token] ? $definition['label'] : '';
            case 'money':
                return (float) $details[$token] > 0
                    ? format_price($details[$token], $property->currency, false, true, false)
                    : '';
            default:
                return (string) PropertySchema::displayValue($property, $details, $token, $definition);
        }
    }
}
