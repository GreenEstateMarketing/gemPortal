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

    /** Area units the wizard accepts, as the ASCII codes getSqFeet() understands. */
    public const AREA_INPUT_UNITS = ['ft2' => 'sq ft', 'm2' => 'sq m', 'marla' => 'marla', 'yards' => 'yards', 'kanal' => 'kanal'];

    public static function codeFor(?Category $category): ?string
    {
        $code = $category ? $category->code : null;

        return $code && in_array($code, TypeSchemas::codes(), true) ? $code : null;
    }

    /**
     * Whether a category is residential (Home, or anything under it - including
     * retired Home sub-categories like Room that have no code of their own).
     */
    public static function isHomeCategory(?Category $category): bool
    {
        if (! $category || ! $category->getKey()) {
            return false;
        }

        if ($category->code === 'HOME' || in_array($category->code, TypeSchemas::GROUPS['HOME'], true)) {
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

        $layout = TypeSchemas::for($code);

        foreach (TypeSchemas::COMMON as $slug => $common) {
            if (isset($layout[$slug])) {
                $layout[$slug]['fields'] = array_merge($layout[$slug]['fields'], $common['fields']);
            } else {
                $layout[$slug] = $common;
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

                if ($label) {
                    $definition['label'] = $label;
                }

                $fields[$key] = $definition;
            }

            if ($fields) {
                $sections[$slug] = ['label' => $section['label'], 'fields' => $fields];
            }
        }

        return $sections;
    }

    /** Sections reduced to the fields Step 2 collects (column-backed fields belong to Step 1). */
    public static function inputSections(?string $code): array
    {
        $sections = [];

        foreach (self::sections($code) as $slug => $section) {
            $fields = array_filter($section['fields'], fn ($definition) => $definition['type'] !== 'column');

            if ($fields) {
                $sections[$slug] = ['label' => $section['label'], 'fields' => $fields];
            }
        }

        return $sections;
    }

    /** Flat key => definition map of every `details` attribute a type collects. */
    public static function inputFields(?string $code): array
    {
        $fields = [];

        foreach (self::inputSections($code) as $section) {
            $fields += $section['fields'];
        }

        return $fields;
    }

    public static function options(array $definition): array
    {
        return AttributeRegistry::OPTIONS[$definition['options'] ?? ''] ?? [];
    }

    public static function rules(?string $code): array
    {
        $rules = [
            'details' => 'nullable|array',
            'details_area_unit' => 'nullable|in:' . implode(',', array_keys(self::AREA_INPUT_UNITS)),
        ];

        foreach (self::inputFields($code) as $key => $definition) {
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
        }

        return $rules;
    }

    /** Human field names for validation messages ("Parking Spaces" instead of "details.parking spaces"). */
    public static function validationAttributes(?string $code): array
    {
        $attributes = [];

        foreach (self::inputFields($code) as $key => $definition) {
            $attributes['details.' . $key] = __($definition['label']);
        }

        return $attributes;
    }

    /**
     * Whitelist + cast submitted values for storage. Unknown keys, empty
     * values and unchecked booleans are dropped (absent = "not provided").
     * Areas are converted from the submitted unit into sq ft.
     */
    public static function sanitize(?string $code, array $input, string $areaUnit = 'ft2'): array
    {
        $clean = [];

        foreach (self::inputFields($code) as $key => $definition) {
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

        return $clean;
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

        foreach (self::sections(self::codeForProperty($property)) as $slug => $section) {
            $items = [];

            foreach ($section['fields'] as $key => $definition) {
                if (! $includeColumns && $definition['type'] === 'column') {
                    continue;
                }

                $value = self::displayValue($property, $details, $key, $definition);

                if ($value !== null && $value !== '') {
                    $items[] = [
                        'key' => $key,
                        'label' => __($definition['label']),
                        'value' => $value,
                        'type' => $definition['type'],
                    ];
                }
            }

            if ($items) {
                $sections[$slug] = ['label' => __($section['label']), 'items' => $items];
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

            return (string) $value;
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

    public static function formatArea(float $sqFt): string
    {
        $unit = area_unit();

        return (function_exists('getDefaultAreaByUnit') ? getDefaultAreaByUnit($sqFt, $unit) : $sqFt) . ' ' . $unit;
    }
}
