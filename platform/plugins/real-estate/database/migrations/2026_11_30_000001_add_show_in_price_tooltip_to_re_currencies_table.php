<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-controlled list of currencies shown in the hover tooltip on property
 * prices ("this price in other currencies"). The visitor's own currency is
 * left out of the tooltip at render time. Starts with PKR, USD, GBP, EUR, AED.
 */
class AddShowInPriceTooltipToReCurrenciesTable extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('re_currencies', 'show_in_price_tooltip')) {
            Schema::table('re_currencies', function (Blueprint $table) {
                $table->boolean('show_in_price_tooltip')->default(false)->after('is_default');
            });

            DB::table('re_currencies')
                ->whereIn(DB::raw('UPPER(title)'), ['PKR', 'USD', 'GBP', 'EUR', 'AED'])
                ->update(['show_in_price_tooltip' => true]);
        }
    }

    public function down()
    {
        if (Schema::hasColumn('re_currencies', 'show_in_price_tooltip')) {
            Schema::table('re_currencies', function (Blueprint $table) {
                $table->dropColumn('show_in_price_tooltip');
            });
        }
    }
}
