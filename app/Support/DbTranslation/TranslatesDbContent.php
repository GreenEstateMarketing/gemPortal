<?php

namespace App\Support\DbTranslation;

/**
 * Machine-translates a model's text fields for Urdu visitors.
 *
 * The model lists its fields in a `protected array $dbTranslatable`
 * property. Reading one of them ($model->name, toArray(), JSON) returns the
 * stored translation when translation is active for the request; the raw
 * attributes are never touched, so saving and dirty checks keep the
 * English text. Every save queues changed fields for translation, whatever
 * code path did the save (admin, wizard, settings, API).
 */
trait TranslatesDbContent
{
    public static function bootTranslatesDbContent(): void
    {
        static::saved(function ($model) {
            $translator = app(DbTranslator::class);
            $attributes = $model->getAttributes();

            foreach ($model->getDbTranslatableFields() as $field) {
                if (!array_key_exists($field, $attributes)) {
                    continue;
                }

                if ($model->wasRecentlyCreated || $model->wasChanged($field)) {
                    $translator->queue($attributes[$field]);
                }
            }
        });
    }

    /** @return array<int, string> */
    public function getDbTranslatableFields(): array
    {
        return property_exists($this, 'dbTranslatable') ? $this->dbTranslatable : [];
    }

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if (is_string($value) && $value !== '' && in_array($key, $this->getDbTranslatableFields(), true)) {
            return app(DbTranslator::class)->translate($value);
        }

        return $value;
    }

    /**
     * Eloquent's Builder::pluck() only runs values through the model when
     * this returns true, so reporting translatable fields here makes every
     * Model::pluck('name', 'id') come back translated. (pluck() is the only
     * caller of this method in the framework.)
     */
    public function hasAnyGetMutator($key)
    {
        if (parent::hasAnyGetMutator($key)) {
            return true;
        }

        return in_array($key, $this->getDbTranslatableFields(), true)
            && app(DbTranslator::class)->enabled();
    }

    public function attributesToArray()
    {
        $attributes = parent::attributesToArray();

        $translator = app(DbTranslator::class);

        if (!$translator->enabled()) {
            return $attributes;
        }

        foreach ($this->getDbTranslatableFields() as $field) {
            if (isset($attributes[$field]) && is_string($attributes[$field])) {
                $attributes[$field] = $translator->translate($attributes[$field]);
            }
        }

        return $attributes;
    }

    /** The stored (English) value of a field, for "Show original". */
    public function untranslated(string $field): mixed
    {
        return $this->getAttributes()[$field] ?? null;
    }

    /** Whether the field is currently being shown machine-translated. */
    public function isShownTranslated(string $field): bool
    {
        $original = $this->untranslated($field);

        return is_string($original) && $original !== '' && $this->getAttribute($field) !== $original;
    }
}
