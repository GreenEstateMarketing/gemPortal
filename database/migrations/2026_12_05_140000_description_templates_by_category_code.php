<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Description templates follow the fixed, code-identified categories (SCRUM-116).
 *
 *  - description_template.category_code: links a template to a type code
 *    (FLAT...), a group (HOME / COMMERCIAL / PLOTS) or DEFAULT; looked up
 *    type -> group -> DEFAULT. category_id becomes optional (kept in sync).
 *  - Placeholders $a-$g converted to named tokens ({bedrooms}, {area}...).
 *    The original text is kept in detail_legacy for down().
 *  - Templates on retired categories (no code) are unpublished, not deleted.
 *  - COMMERCIAL and DEFAULT templates added (if missing) so every type gets
 *    a description.
 *  - re_properties.description_custom: 1 = hand-written, never regenerated.
 *
 * Self-contained on purpose (no calls into app classes).
 */
class DescriptionTemplatesByCategoryCode extends Migration
{
    protected const LEGACY = [
        '$c $e' => '{area}',
        '$a' => '{bedrooms}',
        '$b' => '{bathrooms}',
        '$c' => '{area}',
        '$d' => '{listing_type}',
        '$e' => '',
        '$f' => '{category}',
        '$g' => '{floors}',
    ];

    protected const NEW_TEMPLATES = [
        'COMMERCIAL' => '{category} for {listing_type}[ in {city_area}][, {city}].[ It offers {area} of space.][ Floors: {floors}.][ Built in {built_in}.][ Condition: {condition}.][ Parking for {parking_spaces} vehicles.][ {generator} backup available.][ {cctv} installed.][ {highlights}] Get in touch to arrange a viewing.',
        'DEFAULT' => '{category} for {listing_type}[ in {city_area}][, {city}].[ It covers {area}.][ It has {bedrooms} bedrooms and {bathrooms} bathrooms.][ Built in {built_in}.][ {highlights}] Get in touch to arrange a viewing.',
    ];

    public function up()
    {
        Schema::table('description_template', function (Blueprint $table) {
            if (! Schema::hasColumn('description_template', 'category_code')) {
                $table->string('category_code', 40)->nullable()->unique()->after('category_id');
            }
            if (! Schema::hasColumn('description_template', 'detail_legacy')) {
                $table->text('detail_legacy')->nullable()->after('detail');
                $table->integer('status_legacy')->nullable()->after('status');
            }
        });

        DB::statement('ALTER TABLE description_template MODIFY category_id INT NULL');

        if (! Schema::hasColumn('re_properties', 'description_custom')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->boolean('description_custom')->default(false)->after('description');
            });

            // With the "description editable" flag on, users may have
            // hand-edited their descriptions - never regenerate those.
            if (DB::table('settings')->where('key', 'feature_flag_wizard_description_editable')->value('value')) {
                DB::table('re_properties')
                    ->whereNotNull('description')->where('description', '!=', '')
                    ->update(['description_custom' => true]);
            }
        }

        $codes = DB::table('re_categories')->whereNotNull('code')->pluck('code', 'id');

        foreach (DB::table('description_template')->whereNull('category_code')->get() as $template) {
            $code = $codes[$template->category_id] ?? null;
            $taken = $code && DB::table('description_template')->where('category_code', $code)->exists();

            DB::table('description_template')->where('id', $template->id)->update([
                'category_code' => $taken ? null : $code,
                // Retired category (e.g. Room) or duplicate: keep, but unpublish.
                'status' => ($code && ! $taken) ? $template->status : 0,
                'detail_legacy' => $template->detail,
                'status_legacy' => $template->status,
                'detail' => $this->convert($template->detail),
                'updated_at' => now(),
            ]);
        }

        foreach (self::NEW_TEMPLATES as $code => $detail) {
            if (! DB::table('description_template')->where('category_code', $code)->exists()) {
                DB::table('description_template')->insert([
                    'name' => ucfirst(strtolower($code)) . ' (auto)',
                    'detail' => $detail,
                    'type' => 'Property',
                    'status' => 1,
                    'category_id' => null,
                    'category_code' => $code,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down()
    {
        DB::table('description_template')->whereIn('category_code', array_keys(self::NEW_TEMPLATES))
            ->whereNull('detail_legacy')->where('name', 'like', '%(auto)')->delete();

        foreach (DB::table('description_template')->whereNotNull('detail_legacy')->get() as $template) {
            DB::table('description_template')->where('id', $template->id)->update([
                'detail' => $template->detail_legacy,
                'status' => $template->status_legacy ?? $template->status,
            ]);
        }

        // Rows created after up() with no category_id can't satisfy NOT NULL again.
        DB::table('description_template')->whereNull('category_id')->delete();
        DB::statement('ALTER TABLE description_template MODIFY category_id INT NOT NULL');

        Schema::table('description_template', function (Blueprint $table) {
            $table->dropUnique(['category_code']);
            $table->dropColumn(['category_code', 'detail_legacy', 'status_legacy']);
        });

        if (Schema::hasColumn('re_properties', 'description_custom')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->dropColumn('description_custom');
            });
        }
    }

    protected function convert(?string $text): string
    {
        $text = strtr((string) $text, ['$c $e' => self::LEGACY['$c $e']]);

        return strtr($text, array_diff_key(self::LEGACY, ['$c $e' => true]));
    }
}
