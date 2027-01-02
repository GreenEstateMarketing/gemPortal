<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The admin agent form no longer asks for a City Area (the coverage map
 * outlines the picked city instead), so new agents are saved without one.
 * Existing values are kept as they are.
 */
class MakeReAccountsCityAreaIdNullable extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('re_accounts', 'city_area_id')) {
            return;
        }

        Schema::table('re_accounts', function (Blueprint $table) {
            $table->string('city_area_id', 256)->nullable()->default(null)->change();
        });
    }

    public function down()
    {
        if (! Schema::hasColumn('re_accounts', 'city_area_id')) {
            return;
        }

        DB::table('re_accounts')->whereNull('city_area_id')->update(['city_area_id' => '']);

        Schema::table('re_accounts', function (Blueprint $table) {
            $table->string('city_area_id', 256)->nullable(false)->change();
        });
    }
}
