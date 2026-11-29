<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Machine translations of database text (property titles, descriptions,
 * category names, theme options...), keyed by a hash of the English
 * source text rather than by model id. See App\Support\DbTranslation.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('db_translations', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 40);
            $table->string('locale', 10);
            $table->longText('source');
            $table->longText('value')->nullable();
            $table->string('status', 10)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            // Characters actually sent to the provider (visible text only for
            // large HTML), used for the monthly free-tier budget.
            $table->unsignedInteger('billed_chars')->default(0);
            $table->timestamp('translated_at')->nullable();
            $table->timestamps();

            $table->unique(['hash', 'locale']);
            $table->index(['status', 'locale']);
            $table->index('translated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('db_translations');
    }
};
