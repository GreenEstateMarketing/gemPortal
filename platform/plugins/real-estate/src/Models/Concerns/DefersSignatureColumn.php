<?php

namespace Botble\RealEstate\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Keeps the `signature` LONGBLOB (a PNG, often several hundred KB) out of
 * ordinary queries on re_accounts / members.
 *
 * Without this, every `select *` on these tables - the logged-in user on
 * each request, a property's author, the homepage agent cards - pulled the
 * full image from MySQL even though only the settings page and contract
 * PDFs ever use it.
 *
 * Nothing about the data or schema changes: the column stays where it is.
 * A global scope swaps `*` / `table.*` for an explicit column list without
 * `signature`, and reading `$model->signature` fetches it on demand with a
 * single-column query. Writing it (fill/save) works exactly as before.
 */
trait DefersSignatureColumn
{
    public static function bootDefersSignatureColumn(): void
    {
        static::addGlobalScope('defer_signature', function (Builder $builder) {
            $model = $builder->getModel();
            $query = $builder->getQuery();
            $table = $model->getTable();

            // A bare `select *` across a join also returns the joined table's
            // columns - leave those queries untouched rather than change what
            // they return.
            $hasJoins = ! empty($query->joins);

            if ($query->columns === null) {
                if (! $hasJoins) {
                    $query->columns = $model->columnsWithoutSignature();
                }

                return;
            }

            $columns = [];
            foreach ($query->columns as $column) {
                if ($column === $table . '.*' || ($column === '*' && ! $hasJoins)) {
                    array_push($columns, ...$model->columnsWithoutSignature());
                } else {
                    $columns[] = $column;
                }
            }

            $query->columns = $columns;
        });
    }

    /**
     * Table-qualified column list minus `signature`. Cached because it only
     * changes with a migration (deploys run optimize:clear, which clears it).
     */
    public function columnsWithoutSignature(): array
    {
        $table = $this->getTable();

        try {
            $all = Cache::rememberForever('defer_signature_columns:' . $table, function () use ($table) {
                return Schema::getColumnListing($table);
            });
        } catch (Throwable $exception) {
            $all = Schema::getColumnListing($table);
        }

        if (empty($all)) {
            return [$table . '.*'];
        }

        return array_map(function ($column) use ($table) {
            return $table . '.' . $column;
        }, array_values(array_diff($all, ['signature'])));
    }

    /**
     * Same answer as `! empty($this->signature)`, but when the bytes aren't
     * loaded it asks MySQL with a tiny EXISTS query instead of pulling the
     * whole image just to check it's there (layouts call hasSignature() on
     * every account/member page).
     */
    public function signaturePresent(): bool
    {
        if (array_key_exists('signature', $this->attributes) || ! $this->exists) {
            return ! empty($this->attributes['signature'] ?? null);
        }

        return static::withoutGlobalScope('defer_signature')
            ->whereKey($this->getKey())
            ->whereNotNull('signature')
            ->where('signature', '!=', '')
            ->exists();
    }

    /**
     * Lazy-loads the signature bytes the first time they're read, if the
     * row was fetched without them.
     */
    public function getSignatureAttribute($value)
    {
        if (array_key_exists('signature', $this->attributes) || ! $this->exists) {
            return $value;
        }

        $bytes = static::withoutGlobalScope('defer_signature')
            ->whereKey($this->getKey())
            ->value('signature');

        // Store it as unchanged so a later save() doesn't rewrite the blob.
        $this->attributes['signature'] = $bytes;
        $this->syncOriginalAttribute('signature');

        return $bytes;
    }
}
