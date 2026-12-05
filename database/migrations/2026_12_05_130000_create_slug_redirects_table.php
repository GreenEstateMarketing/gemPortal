<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers every slug a record used to have, so renaming a property /
 * project / category (which re-slugs it) 301-redirects old links instead of
 * turning them into 404s. Written by Botble\Slug\Models\Slug's updating hook.
 */
class CreateSlugRedirectsTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('slug_redirects')) {
            return;
        }

        Schema::create('slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('old_key', 255);
            $table->string('prefix', 120)->nullable();
            $table->string('reference_type', 255);
            $table->unsignedBigInteger('reference_id');
            $table->timestamps();

            $table->index(['old_key', 'prefix']);
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('slug_redirects');
    }
}
