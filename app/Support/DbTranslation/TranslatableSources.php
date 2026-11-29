<?php

namespace App\Support\DbTranslation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Walks every text that is translated: the $dbTranslatable fields of the
 * models in config('db-translation.models') and the visitor-facing theme
 * options. Used by translations:backfill and translations:prune.
 */
class TranslatableSources
{
    /**
     * @param  callable(string $text, string $origin): void  $callback
     */
    public function each(callable $callback, ?string $onlyModel = null): void
    {
        foreach ((array) config('db-translation.models', []) as $class) {
            if ($onlyModel && class_basename($class) !== $onlyModel && $class !== $onlyModel) {
                continue;
            }

            if (!class_exists($class)) {
                continue;
            }

            $model = new $class();

            if (!method_exists($model, 'getDbTranslatableFields')) {
                continue;
            }

            $table = $model->getTable();

            if (!Schema::hasTable($table)) {
                continue;
            }

            $fields = array_values(array_filter(
                $model->getDbTranslatableFields(),
                fn ($field) => Schema::hasColumn($table, $field)
            ));

            if (!$fields) {
                continue;
            }

            $key = $model->getKeyName();

            DB::table($table)
                ->select(array_merge([$key], $fields))
                ->orderBy($key)
                ->chunk(500, function ($rows) use ($fields, $callback, $class) {
                    foreach ($rows as $row) {
                        foreach ($fields as $field) {
                            if (is_string($row->{$field}) && $row->{$field} !== '') {
                                $callback($row->{$field}, class_basename($class) . '.' . $field);
                            }
                        }
                    }
                });
        }

        if ($onlyModel && $onlyModel !== 'theme') {
            return;
        }

        foreach ($this->themeOptionValues() as $key => $value) {
            $callback($value, 'theme.' . $key);
        }

        // Per-record custom SEO title/description (seo-helper meta box).
        if (Schema::hasTable('meta_boxes')) {
            foreach (DB::table('meta_boxes')->where('meta_key', 'seo_meta')->pluck('meta_value') as $json) {
                $meta = json_decode((string) $json, true)[0] ?? [];

                foreach (['seo_title', 'seo_description'] as $field) {
                    if (!empty($meta[$field]) && is_string($meta[$field])) {
                        $callback($meta[$field], 'seo.' . $field);
                    }
                }
            }
        }
    }

    /** @return array<string, string> option key => value */
    protected function themeOptionValues(): array
    {
        $theme = setting('theme');

        if (!$theme) {
            return [];
        }

        $prefix = 'theme-' . $theme . '-';
        $patterns = (array) config('db-translation.theme_option_keys', []);

        $values = [];

        foreach (DB::table('settings')->where('key', 'like', $prefix . '%')->get(['key', 'value']) as $row) {
            $optionKey = Str::after($row->key, $prefix);

            if (is_string($row->value) && $row->value !== '' && Str::is($patterns, $optionKey)) {
                $values[$optionKey] = $row->value;
            }
        }

        return $values;
    }
}
