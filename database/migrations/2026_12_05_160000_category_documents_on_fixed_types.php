<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Category Documents follow the fixed property types (SCRUM-116).
 *
 * Attachments stay linked by category_id (the category sync kept every id),
 * so links on the 11 fixed types are kept as they are. Links on retired
 * categories (Room, Upper/Lower Portion - no code) or on categories that no
 * longer exist can never be used again; they are removed, after being copied
 * to category_documents_scrum116_backup so down() can restore them.
 *
 * Self-contained (type codes inlined) and plain SQL for the writes, after
 * MySQL error 1615 on the dev host with prepared statements.
 */
class CategoryDocumentsOnFixedTypes extends Migration
{
    protected const BACKUP_TABLE = 'category_documents_scrum116_backup';

    protected const TYPE_CODES = [
        'COMMERCIAL_BUILDING', 'FACTORY', 'INDUSTRIAL', 'OFFICE', 'SHOP',
        'FLAT', 'HOUSE',
        'COMMERCIAL_PLOT', 'INDUSTRIAL_PLOT', 'AGRICULTURAL_PLOT', 'RESIDENTIAL_PLOT',
    ];

    public function up()
    {
        $validIds = DB::table('re_categories')->whereIn('code', self::TYPE_CODES)->pluck('id')->map(fn ($id) => (int) $id);

        $removeIds = DB::table('category_documents')
            ->when($validIds->isNotEmpty(), fn ($query) => $query->whereNotIn('category_id', $validIds))
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        $kept = DB::table('category_documents')->count() - $removeIds->count();

        if ($removeIds->isNotEmpty()) {
            if (! Schema::hasTable(self::BACKUP_TABLE)) {
                DB::unprepared('CREATE TABLE ' . self::BACKUP_TABLE . ' LIKE category_documents');
            }

            foreach ($removeIds->chunk(500) as $chunk) {
                $list = $chunk->implode(',');
                DB::unprepared('INSERT IGNORE INTO ' . self::BACKUP_TABLE . " SELECT * FROM category_documents WHERE id IN ({$list})");
                DB::unprepared("DELETE FROM category_documents WHERE id IN ({$list})");
            }
        }

        info(sprintf('Category documents on fixed types: %d kept, %d removed (retired/missing category).', $kept, $removeIds->count()));
    }

    public function down()
    {
        if (Schema::hasTable(self::BACKUP_TABLE)) {
            DB::unprepared('INSERT IGNORE INTO category_documents SELECT * FROM ' . self::BACKUP_TABLE);
            Schema::drop(self::BACKUP_TABLE);
        }
    }
}
