<?php

namespace Botble\RealEstate\Supports\PropertyAttributes;

use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\Property;

/**
 * SCRUM-116 - the one API the wizard, validation, saving and the detail page
 * use to work with per-type property details. See AttributeRegistry for the
 * attribute definitions and TypeSchemas for the per-type section layout.
 */
class PropertySchema
{
    /** Attribute types stored in the `details` JSON (everything except columns). */
    protected const NUMERIC_TYPES = ['int', 'decimal', 'money', 'area', 'length', 'year'];

    /** Wizard steps that collect `details` (SCRUM-119): sections default to 'information'. */
    public const STEP_INFORMATION = 'information';
    public const STEP_DOCUMENTS = 'documents';

    /** Area units the wizard accepts, as the ASCII codes getSqFeet() understands. */
    // Same units and order as area_unit_labels() (Sq.ft, Sq.yards, Sq.meters, Marla).
    public const AREA_INPUT_UNITS = ['ft2' => 'Sq.ft', 'yards' => 'Sq.yards', 'm2' => 'Sq.meters', 'marla' => 'Marla'];

    public static function codeFor(?Category $category): ?string
    {
        $code = $category ? $category->code : null;

        return $code && in_array($code, TypeSchemas::codes(), true) ? $code : null;
    }

    /**
     * Whether a category is residential (Home, or anything under it - including
     * retired Home sub-categories like Room that have no code of their own -
     * and a Commercial Property Apartment). Only decides the Bedrooms /
     * Bathrooms stats on the property and print pages.
     */
    public static function isHomeCategory(?Category $category): bool
    {
        if (! $category || ! $category->getKey()) {
            return false;
        }

        // SCRUM-123 / SCRUM-124 - a Commercial Property Apartment and an
        // Apartment Unit in an Apartment Building have bedrooms / bathrooms too.
        if (in_array($category->code, ['HOME', 'APARTMENT', 'APARTMENT_BUILDING_UNIT'], true) || in_array($category->code, TypeSchemas::GROUPS['HOME'], true)) {
            return true;
        }

        if (! $category->code && (int) $category->parent_id) {
            return optional(Category::find($category->parent_id))->code === 'HOME';
        }

        return false;
    }

    public static function codeForProperty(Property $property): ?string
    {
        return $property->category_id ? self::codeFor($property->category) : null;
    }

    /**
     * Resolved sections for a type code: [slug => ['label' => ..., 'fields' => [key => definition]]],
     * with per-type label overrides applied and the common sections merged in.
     */
    public static function sections(?string $code): array
    {
        if (! $code) {
            return [];
        }

        $layout = TypeSchemas::LOCATION + TypeSchemas::for($code);

        if (TypeSchemas::usesCommon($code)) {
            foreach (TypeSchemas::COMMON as $slug => $common) {
                if (isset($layout[$slug])) {
                    $layout[$slug]['fields'] = array_merge($layout[$slug]['fields'], $common['fields']);
                } else {
                    $layout[$slug] = $common;
                }
            }
        }

        $sections = [];

        foreach ($layout as $slug => $section) {
            $fields = [];

            foreach ($section['fields'] as $index => $entry) {
                [$key, $label] = is_int($index) ? [$entry, null] : [$index, $entry];
                $definition = AttributeRegistry::get($key);

                if (! $definition) {
                    continue;
                }

                // A per-type override: a plain label, or (SCRUM-122) an array
                // merged into the definition (label, options, display, choices...).
                if (is_array($label)) {
                    $definition = $label + $definition;
                } elseif ($label) {
                    $definition['label'] = $label;
                }

                // The number leading the title is required (see TypeSchemas::TITLE_NUMBER_FIELDS).
                if ($key === TypeSchemas::titleNumberField($code)) {
                    $definition['required'] = true;
                }

                $fields[$key] = $definition;
            }

            if ($fields) {
                $sections[$slug] = [
                    'label' => $section['label'],
                    'fields' => $fields,
                    'slot' => $section['slot'] ?? null,
                    'step' => $section['step'] ?? self::STEP_INFORMATION,
                    'subheadings' => $section['subheadings'] ?? [],
                    // SCRUM-123 - heading over a run of sections ("Commercial Unit Information").
                    'group' => $section['group'] ?? null,
                    // Rendered with the specs, before Description / map.
                    'lead' => ! empty($section['lead']),
                ];
            }
        }

        return $sections;
    }

    /**
     * Sections reduced to the `details` fields the wizard collects
     * (column-backed fields are real re_properties columns), optionally
     * only those of one wizard step.
     */
    public static function inputSections(?string $code, ?string $step = null): array
    {
        $sections = [];

        foreach (self::sections($code) as $slug => $section) {
            if ($step !== null && $section['step'] !== $step) {
                continue;
            }

            $fields = array_filter($section['fields'], fn ($definition) => $definition['type'] !== 'column');

            if ($fields) {
                $sections[$slug] = ['fields' => $fields] + $section;
            }
        }

        return $sections;
    }

    /**
     * Sections a wizard step renders. Like inputSections(), except a 'specs'
     * slot keeps its column fields (Plot Area = the square column), since
     * there they are real inputs rather than display-only references.
     */
    public static function stepSections(?string $code, string $step = self::STEP_INFORMATION): array
    {
        $sections = [];

        foreach (self::sections($code) as $slug => $section) {
            if ($section['step'] !== $step) {
                continue;
            }

            if ($section['slot'] !== 'specs') {
                // Columns are display-only references here, unless marked as
                // an input (SCRUM-122: the House Bedrooms / Bathrooms pills).
                $section['fields'] = array_filter($section['fields'], fn ($definition) => $definition['type'] !== 'column' || ! empty($definition['input']));
            }

            if ($section['fields']) {
                $sections[$slug] = $section;
            }
        }

        return $sections;
    }

    /**
     * SCRUM-127 - every section of a type's form, in the order the wizard
     * shows them: Step 1 (basic, Location, specifications, `lead` sections,
     * the rest - see wizard/partials/information-dynamic) then the Documents
     * step. The property page / print / review list details in this order.
     */
    public static function formSections(?string $code): array
    {
        $information = self::stepSections($code);
        $bySlot = fn (callable $test) => array_filter($information, $test);

        $ordered = $bySlot(fn ($section) => $section['slot'] === 'basic')
            + $bySlot(fn ($section) => $section['slot'] === 'location')
            + $bySlot(fn ($section) => $section['slot'] === 'specs')
            + $bySlot(fn ($section) => ! $section['slot'] && $section['lead']);

        // Then the rest of Step 1 in schema order, then the Documents step.
        return $ordered + array_diff_key($information, $ordered) + self::stepSections($code, self::STEP_DOCUMENTS);
    }

    /** SCRUM-119 - the free-text location fields every type collects (TypeSchemas::LOCATION). */
    public static function locationFields(): array
    {
        $fields = [];

        foreach (TypeSchemas::LOCATION['location']['fields'] as $key) {
            if ($definition = AttributeRegistry::get($key)) {
                $fields[$key] = $definition;
            }
        }

        return $fields;
    }

    /** Flat key => definition map of every `details` attribute a type collects (optionally on one step). */
    public static function inputFields(?string $code, ?string $step = null): array
    {
        $fields = [];

        foreach (self::inputSections($code, $step) as $section) {
            $fields += $section['fields'];
        }

        return $fields;
    }

    public static function options(array $definition): array
    {
        return AttributeRegistry::OPTIONS[$definition['options'] ?? ''] ?? [];
    }

    public static function rules(?string $code, ?string $step = null): array
    {
        $rules = [
            'details' => 'nullable|array',
            'details_area_unit' => 'nullable|in:' . implode(',', array_keys(self::AREA_INPUT_UNITS)),
        ];

        foreach (self::inputFields($code, $step) as $key => $definition) {
            $max = $definition['max'] ?? null;
            $field = 'details.' . $key;

            switch ($definition['type']) {
                case 'bool':
                    $rules[$field] = 'nullable|boolean';

                    break;
                case 'int':
                    $rules[$field] = 'nullable|integer|min:0|max:' . ($max ?? 1000000);

                    break;
                case 'decimal':
                case 'money':
                case 'area':
                case 'length':
                    $rules[$field] = 'nullable|numeric|min:0|max:' . ($max ?? 999999999999);

                    break;
                case 'year':
                    $rules[$field] = 'nullable|integer|min:1800|max:' . (date('Y') + 10);

                    break;
                case 'date':
                    $rules[$field] = 'nullable|date';

                    break;
                case 'select':
                    $rules[$field] = 'nullable|in:' . implode(',', array_keys(self::options($definition)));

                    break;
                case 'multiselect':
                    $rules[$field] = 'nullable|array';
                    $rules[$field . '.*'] = 'in:' . implode(',', array_keys(self::options($definition)));

                    break;
                case 'url':
                    $rules[$field] = 'nullable|url|max:' . ($max ?? 500);

                    break;
                default:
                    $rules[$field] = 'nullable|string|max:' . ($max ?? 255);
            }

            if (! empty($definition['required'])) {
                $rules[$field] = preg_replace('/^nullable\|/', 'required|', $rules[$field]);
            }
        }

        // While a "fills" bool is ticked its target holds text, not a number;
        // sanitize() sets that text itself.
        foreach (self::fillOverrides($code, $step) as $targetKey => $override) {
            if (isset($rules['details.' . $targetKey])) {
                $rules['details.' . $targetKey] = 'exclude_if:details.' . $override['key'] . ',true,1|' . $rules['details.' . $targetKey];
            }
        }

        return $rules;
    }

    /** Human field names for validation messages ("Parking Spaces" instead of "details.parking spaces"). */
    public static function validationAttributes(?string $code, ?string $step = null): array
    {
        $attributes = [];

        foreach (self::inputFields($code, $step) as $key => $definition) {
            $attributes['details.' . $key] = __($definition['label']);
        }

        return $attributes;
    }

    /**
     * Whitelist + cast submitted values for storage. Unknown keys, empty
     * values and unchecked booleans are dropped (absent = "not provided").
     * Areas are converted from the submitted unit into sq ft.
     */
    public static function sanitize(?string $code, array $input, string $areaUnit = 'ft2', ?string $step = null): array
    {
        $clean = [];

        foreach (self::inputFields($code, $step) as $key => $definition) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];

            if (is_string($value)) {
                $value = trim($value);
            }

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            switch ($definition['type']) {
                case 'bool':
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        $clean[$key] = true;
                    }

                    break;
                case 'int':
                case 'year':
                    $clean[$key] = (int) $value;

                    break;
                case 'area':
                    $clean[$key] = round((float) getSqFeet((float) $value, $areaUnit), 2);

                    break;
                case 'decimal':
                case 'money':
                case 'length':
                    $clean[$key] = round((float) $value, 2);

                    break;
                case 'multiselect':
                    $allowed = array_keys(self::options($definition));
                    $values = array_values(array_intersect((array) $value, $allowed));

                    if ($values) {
                        $clean[$key] = $values;
                    }

                    break;
                default:
                    $clean[$key] = (string) $value;
            }
        }

        // A ticked "fills" bool (CAA) sets its target field to its text.
        foreach (self::fillOverrides($code, $step) as $targetKey => $override) {
            if (! empty($clean[$override['key']])) {
                $clean[$targetKey] = $override['text'];
            }
        }

        return $clean;
    }

    /**
     * Inline bools that fill another field with text while ticked, e.g. CAA
     * makes Height of the Building "CAA (Civil Aviation Authority)".
     *
     * @return array target key => ['key' => bool key, 'text' => label]
     */
    public static function fillOverrides(?string $code, ?string $step = null): array
    {
        static $memo = [];
        $memoKey = $code . '|' . $step;

        if (isset($memo[$memoKey])) {
            return $memo[$memoKey];
        }

        $overrides = [];

        foreach (self::inputFields($code, $step) as $key => $definition) {
            if (! empty($definition['fills']) && ! empty($definition['fills_key'])) {
                $overrides[$definition['fills_key']] = ['key' => $key, 'text' => $definition['fills']];
            }
        }

        return $memo[$memoKey] = $overrides;
    }

    /**
     * SCRUM-119 - details are collected on two wizard steps. Saving one step
     * replaces only that step's keys: the other step's values are kept, and
     * keys outside the type's schema (e.g. after a category switch) dropped.
     */
    public static function mergeStep(?string $code, array $existing, array $input, string $areaUnit, string $step): array
    {
        $otherStepKeys = array_diff_key(self::inputFields($code), self::inputFields($code, $step));

        return array_intersect_key($existing, $otherStepKeys) + self::sanitize($code, $input, $areaUnit, $step);
    }

    /** Stored value prepared for a wizard input (areas converted into the wizard's unit). */
    public static function inputValue(array $details, string $key, array $definition, string $areaUnit = 'ft2')
    {
        $value = $details[$key] ?? null;

        if ($value === null) {
            return $definition['type'] === 'multiselect' ? [] : null;
        }

        if ($definition['type'] === 'area' && $areaUnit !== 'ft2') {
            $factor = (float) getSqFeet(1, $areaUnit);

            return $factor > 0 ? round($value / $factor, 2) : $value;
        }

        return $value;
    }

    /**
     * Sections for display: only filled attributes, and only sections that
     * have at least one (per the ticket's FE rules). Values are formatted.
     *
     * @return array<string, array{label: string, items: array<int, array{key: string, label: string, value: string, type: string}>}>
     */
    public static function displaySections(Property $property, bool $includeColumns = true): array
    {
        $details = $property->details ?: [];
        $sections = [];

        // SCRUM-127 - the form's sections, in the form's order.
        foreach (self::formSections(self::codeForProperty($property)) as $slug => $section) {
            $items = [];
            // A form sub-header ("Setbacks", "Garage Parkings"...) goes on the
            // first shown value at or after the field it heads, so it isn't
            // lost when that field was left empty.
            $pendingSubheading = null;

            foreach ($section['fields'] as $key => $definition) {
                if (isset($section['subheadings'][$key])) {
                    $pendingSubheading = $section['subheadings'][$key];
                }

                if (! $includeColumns && $definition['type'] === 'column') {
                    continue;
                }

                // The price is in the header / review summary already.
                if (($definition['display'] ?? null) === 'price') {
                    continue;
                }

                $value = self::displayValue($property, $details, $key, $definition);

                if ($value !== null && $value !== '') {
                    $items[] = [
                        'key' => $key,
                        'label' => __($definition['label']),
                        'value' => $value,
                        'type' => $definition['type'],
                        'subheading' => null,
                        'sqft' => self::areaSqFt($property, $details, $key, $definition, $value),
                    ];

                    if ($pendingSubheading && $definition['type'] !== 'bool') {
                        $items[array_key_last($items)]['subheading'] = __($pendingSubheading);
                        $pendingSubheading = null;
                    }
                }
            }

            if ($items) {
                $sections[$slug] = [
                    'label' => __($section['label']),
                    'items' => $items,
                    'group' => $section['group'] ? __($section['group']) : null,
                ];
            }
        }

        return $sections;
    }

    public static function displayValue(Property $property, array $details, string $key, array $definition): ?string
    {
        if ($definition['type'] === 'column') {
            $value = $property->getAttribute($definition['column']);

            if ($value === null || $value === '' || ($definition['format'] !== 'text' && (float) $value <= 0)) {
                return null;
            }

            if ($definition['format'] === 'area') {
                return self::formatArea((float) $value);
            }

            if (isset($definition['choices'][(int) $value])) {
                return __($definition['choices'][(int) $value]);
            }

            return (string) $value;
        }

        // The CAA tick shows as the Height value itself, not its own "Yes" row.
        if (! empty($definition['fills'])) {
            return null;
        }

        $override = self::fillOverrides(self::codeForProperty($property))[$key] ?? null;
        if ($override && ! empty($details[$override['key']])) {
            return __($override['text']);
        }

        $value = $details[$key] ?? null;

        if ($value === null || $value === '' || $value === [] || $value === false) {
            return null;
        }

        switch ($definition['type']) {
            case 'bool':
                return __('Yes');
            case 'select':
                $label = self::options($definition)[$value] ?? null;

                return $label ? __($label) : null;
            case 'multiselect':
                $options = self::options($definition);
                $labels = array_filter(array_map(fn ($v) => isset($options[$v]) ? __($options[$v]) : null, (array) $value));

                return $labels ? implode(', ', $labels) : null;
            case 'area':
                return self::formatArea((float) $value);
            case 'length':
                return rtrim(rtrim(number_format((float) $value, 2), '0'), '.') . ' ' . __('ft');
            case 'money':
                return function_exists('format_price') ? format_price($value, $property->currency) : number_format((float) $value);
            case 'decimal':
                return rtrim(rtrim(number_format((float) $value, 2), '0'), '.')
                    . (isset($definition['suffix']) ? ' ' . __($definition['suffix']) : '');
            case 'int':
                if (isset($definition['choices'][(int) $value])) {
                    return __($definition['choices'][(int) $value]);
                }

                if ((int) $value === 0 && ! empty($definition['none_option'])) {
                    return __('No');
                }

                return number_format((int) $value);
            case 'date':
                try {
                    return \Carbon\Carbon::parse($value)->translatedFormat('d M Y');
                } catch (\Throwable $e) {
                    return (string) $value;
                }
            default:
                return (string) $value;
        }
    }

    /**
     * SCRUM-129 - the stored sq ft behind an area value shown in the
     * visitor's unit, so the page can tag it (area_html()) for the top-bar
     * unit switch. Null for anything else, or when a fill override ("Not
     * applicable"...) replaced the number.
     */
    protected static function areaSqFt(Property $property, array $details, string $key, array $definition, string $value): ?float
    {
        if ($definition['type'] === 'column') {
            $sqFt = ($definition['format'] ?? null) === 'area' ? $property->getAttribute($definition['column']) : null;
        } else {
            $sqFt = $definition['type'] === 'area' ? ($details[$key] ?? null) : null;
        }

        if (! is_numeric($sqFt) || self::formatArea((float) $sqFt) !== $value) {
            return null;
        }

        return (float) $sqFt;
    }

    public static function formatArea(float $sqFt): string
    {
        $unit = area_unit();

        // Unit word in the page language ("5 مرلہ"); description templates run in English.
        return (function_exists('getDefaultAreaByUnit') ? getDefaultAreaByUnit($sqFt, $unit) : $sqFt) . ' ' . area_unit_word($unit);
    }
}
