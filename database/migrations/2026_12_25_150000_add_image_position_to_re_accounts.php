<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SCRUM-126 - which part of an agent's photo shows in the fixed photo frames
 * on public pages (CSS object-position, e.g. "50% 30%"). Set by dragging the
 * photo on the admin agent form; null = centred.
 */
class AddImagePositionToReAccounts extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('re_accounts', 'image_position')) {
            Schema::table('re_accounts', function (Blueprint $table) {
                $table->string('image_position', 20)->nullable()->after('image_path');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('re_accounts', 'image_position')) {
            Schema::table('re_accounts', function (Blueprint $table) {
                $table->dropColumn('image_position');
            });
        }
    }
}
