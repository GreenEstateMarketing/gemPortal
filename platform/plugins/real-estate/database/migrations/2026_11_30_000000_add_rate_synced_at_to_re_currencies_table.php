<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When currency:update-rates last set (or confirmed) this currency's rate
 * from the live feed. NULL = the rate was entered by hand (or never synced),
 * so the next sync replaces it without the "moved more than 50%" safety
 * check, which only protects rates the feed has already set once.
 *
 * Left NULL for existing rows on purpose: their current rates were entered
 * by hand, so the first sync after deploying replaces them all.
 */
class AddRateSyncedAtToReCurrenciesTable extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('re_currencies', 'rate_synced_at')) {
            Schema::table('re_currencies', function (Blueprint $table) {
                $table->timestamp('rate_synced_at')->nullable()->after('exchange_rate');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('re_currencies', 'rate_synced_at')) {
            Schema::table('re_currencies', function (Blueprint $table) {
                $table->dropColumn('rate_synced_at');
            });
        }
    }
}
