<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Private notes a member or agent keeps against a property (one per user per
 * property). Ownership follows favourite_properties: user_id + user_type
 * ('member' -> members.id, 'agent' -> re_accounts.id), so user_id has no FK.
 */
class CreateRePropertyNotesTable extends Migration
{
    public function up()
    {
        Schema::create('re_property_notes', function (Blueprint $table) {
            $table->bigIncrements('id');
            // re_properties.id is INT UNSIGNED, not BIGINT.
            $table->unsignedInteger('property_id');
            $table->unsignedBigInteger('user_id');
            $table->string('user_type', 20);
            $table->text('notes');
            $table->timestamps();

            $table->unique(['property_id', 'user_id', 'user_type'], 're_property_notes_owner_unique');
            $table->index(['user_id', 'user_type'], 're_property_notes_user_index');
            $table->foreign('property_id')->references('id')->on('re_properties')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('re_property_notes');
    }
}
