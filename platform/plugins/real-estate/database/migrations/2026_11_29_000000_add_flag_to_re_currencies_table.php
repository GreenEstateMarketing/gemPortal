<?php

use Botble\Base\Supports\Language;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Country flag shown next to each currency in the site header's currency
 * picker. Holds a key of Botble's bundled flag set
 * (BASE_LANGUAGE_FLAG_PATH, e.g. "pk", "us"), not an uploaded image.
 * Existing currencies get the flag of their ISO code's country part
 * (PKR -> pk, USD -> us).
 */
class AddFlagToReCurrenciesTable extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('re_currencies', 'flag')) {
            Schema::table('re_currencies', function (Blueprint $table) {
                $table->string('flag', 20)->nullable()->after('symbol');
            });
        }

        $flags = Language::getListLanguageFlags();

        foreach (DB::table('re_currencies')->whereNull('flag')->get(['id', 'title']) as $currency) {
            $guess = strtolower(substr(trim((string) $currency->title), 0, 2));

            if (isset($flags[$guess])) {
                DB::table('re_currencies')->where('id', $currency->id)->update(['flag' => $guess]);
            }
        }
    }

    public function down()
    {
        if (Schema::hasColumn('re_currencies', 'flag')) {
            Schema::table('re_currencies', function (Blueprint $table) {
                $table->dropColumn('flag');
            });
        }
    }
}
