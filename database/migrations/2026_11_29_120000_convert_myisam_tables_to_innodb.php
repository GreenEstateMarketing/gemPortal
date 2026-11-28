<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Converts the remaining MyISAM tables to InnoDB (row-level locking,
 * crash safety, transactions) WITHOUT changing their data.
 *
 * Safety measures, per table:
 * - Only the tables listed below, and only while they are still MyISAM.
 * - `ALTER TABLE ... ENGINE=InnoDB` builds a full copy and only swaps it in
 *   once complete; if it fails, the original table is left untouched.
 * - A fingerprint of every row (row count + checksums over every column,
 *   hex-encoded so binary/geometry values compare byte for byte), the
 *   index definitions and the AUTO_INCREMENT counter are taken before and
 *   after. Any difference switches the table straight back to MyISAM and
 *   stops the migration with an error.
 * - Legacy zero dates ('0000-00-00') are rejected by strict sql_mode during
 *   a rebuild, so the zero-date/strict checks are relaxed for THIS
 *   connection only, only while converting, letting existing values copy
 *   over unchanged; the original sql_mode is restored afterwards.
 *
 * down() converts them back to MyISAM with the same checks.
 */
return new class extends Migration
{
    protected array $tables = [
        'areas',
        'comments',
        'description_template',
        'member_activity_logs',
        'member_voucher',
        'members',
        'ratings',
        'subscription_items',
        'subscriptions',
        'table_properties_check_lists',
        'vouchers',
        'wanted',
    ];

    public function up(): void
    {
        $this->convertAll('MyISAM', 'InnoDB');
    }

    public function down(): void
    {
        $this->convertAll('InnoDB', 'MyISAM');
    }

    protected function convertAll(string $from, string $to): void
    {
        $originalMode = DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        $relaxedMode = implode(',', array_diff(
            array_filter(explode(',', $originalMode)),
            ['STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES', 'NO_ZERO_DATE', 'NO_ZERO_IN_DATE']
        ));

        // MySQL 8 caches information_schema table stats (AUTO_INCREMENT etc.)
        // for up to a day by default - read live values so the before/after
        // comparison can't trip on a stale cache. (MariaDB has no such
        // variable; its values are always live.)
        try {
            DB::statement('SET SESSION information_schema_stats_expiry = 0');
        } catch (Throwable $exception) {
        }

        try {
            DB::statement('SET SESSION sql_mode = ?', [$relaxedMode]);

            foreach ($this->tables as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $engine = $this->engine($table);
                if ($engine === null) {
                    throw new RuntimeException("Could not read the storage engine of `{$table}` - nothing converted.");
                }
                if (strcasecmp($engine, $from) !== 0) {
                    continue; // already converted (or a different engine) - leave it alone
                }

                $before = $this->fingerprint($table);

                DB::statement("ALTER TABLE `{$table}` ENGINE={$to}");

                $after = $this->fingerprint($table);

                if ($before !== $after) {
                    // Put it back the way it was before reporting.
                    DB::statement("ALTER TABLE `{$table}` ENGINE={$from}");

                    throw new RuntimeException(
                        "Converting `{$table}` to {$to} changed its fingerprint - table switched back to {$from}, "
                        . 'migration stopped. Before: ' . json_encode($before) . ' After: ' . json_encode($after)
                    );
                }
            }
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$originalMode]);
        }
    }

    protected function engine(string $table): ?string
    {
        return DB::selectOne(
            'SELECT engine AS engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        )->engine ?? null;
    }

    /**
     * Row count + order-independent checksums of every row's full contents,
     * plus the table's index definitions and AUTO_INCREMENT counter.
     */
    protected function fingerprint(string $table): array
    {
        $columns = array_map(fn ($c) => $c->column_name, DB::select(
            'SELECT column_name AS column_name FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
            [$table]
        ));

        if (empty($columns) || in_array(null, $columns, true)) {
            throw new RuntimeException("Could not read the columns of `{$table}` - nothing converted.");
        }

        $row = 'CONCAT_WS(\'|\', ' . implode(', ', array_map(
            fn ($c) => "IFNULL(HEX(`{$c}`), 'NULL')",
            $columns
        )) . ')';

        $data = DB::selectOne(
            "SELECT COUNT(*) AS row_count,
                    COALESCE(BIT_XOR(CRC32({$row})), 0) AS xor_sum,
                    COALESCE(SUM(CRC32({$row})), 0) AS add_sum,
                    COALESCE(BIT_XOR(CRC32(REVERSE({$row}))), 0) AS xor_rev
             FROM `{$table}`"
        );

        $indexes = array_map(fn ($i) => (array) $i, DB::select(
            'SELECT index_name AS index_name, non_unique AS non_unique, seq_in_index AS seq_in_index,
                    column_name AS column_name, sub_part AS sub_part
             FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ?
             ORDER BY index_name, seq_in_index',
            [$table]
        ));

        $autoIncrement = DB::selectOne(
            'SELECT auto_increment AS auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        )->auto_increment ?? null;

        return [
            'rows' => (int) $data->row_count,
            'xor' => (string) $data->xor_sum,
            'sum' => (string) $data->add_sum,
            'xor_rev' => (string) $data->xor_rev,
            'indexes' => $indexes,
            'auto_increment' => $autoIncrement,
        ];
    }
};
