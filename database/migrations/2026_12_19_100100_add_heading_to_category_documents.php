<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SCRUM-119 - documents in the wizard's Documents & Media step are grouped
 * under a heading ("Ownership") with a sub heading above each upload field
 * ("Allotment / Transfer Letter / Registry").
 *
 * The SCRUM-116 backup table was created LIKE category_documents and is
 * restored with INSERT ... SELECT *, so it gets the same columns to keep
 * that migration's down() working.
 */
class AddHeadingToCategoryDocuments extends Migration
{
    protected const TABLES = ['category_documents', 'category_documents_scrum116_backup'];

    public function up()
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'heading')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->string('heading', 120)->nullable()->after('document_id');
                    $table->string('sub_heading', 120)->nullable()->after('heading');
                });
            }
        }
    }

    public function down()
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'heading')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropColumn(['heading', 'sub_heading']);
                });
            }
        }
    }
}
