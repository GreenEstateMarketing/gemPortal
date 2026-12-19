<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * SCRUM-119 - the documents the Plot forms ask for in Documents & Media,
 * grouped by heading as in the mockup. Attached to all six Plot
 * sub-categories. Only Ownership is required.
 *
 * Re-runnable: documents are matched by name, links by category + document,
 * and existing links get their heading / sub heading / required refreshed.
 *   php artisan db:seed --class='Database\Seeders\Scrum119PlotDocumentsSeeder'
 *
 * Requires the 2026_12_19_100000 (plot categories) and 2026_12_19_100100
 * (category document headings) migrations.
 */
class Scrum119PlotDocumentsSeeder extends Seeder
{
    protected const FILE_TYPES = '.pdf,.doc,.docx,.jpeg,.jpg,.png';

    protected const PLOT_CODES = [
        'RESIDENTIAL_PLOT', 'COMMERCIAL_PLOT', 'APARTMENT_PLOT',
        'INDUSTRIAL_PLOT', 'AGRICULTURAL_PLOT', 'MIXED_USE_PLOT',
    ];

    /** [document name, heading, sub heading, required], in display order. */
    protected const DOCUMENTS = [
        ['Ownership Documents', 'Ownership', 'Allotment / Transfer Letter / Fard-e-Malkiat / Registry / Mutation', true],
        ['NEC / NOC Document', 'NEC / NOC / Verification of Ownership', 'NEC / NOC Document', false],
        ['Physical Possession Documents', 'Physical Possession', 'Possession Certificate / Letter / Site Plan', false],
        ['Project LOP', 'Project Approval Status', 'LOP', false],
        ['Project NOC', 'Project Approval Status', 'NOC', false],
        ['Other Property Documents', 'Other Property Documents', 'Other Property Documents', false],
    ];

    public function run()
    {
        $categoryIds = DB::table('re_categories')->whereIn('code', self::PLOT_CODES)->pluck('id');

        if ($categoryIds->isEmpty()) {
            $this->command->warn('No plot categories found - run the SCRUM-119 migrations first.');

            return;
        }

        foreach (self::DOCUMENTS as [$name, $heading, $subHeading, $required]) {
            $documentId = $this->documentId($name);

            foreach ($categoryIds as $categoryId) {
                $values = [
                    'heading' => $heading,
                    'sub_heading' => $subHeading,
                    'required' => $required,
                    'updated_at' => now(),
                ];

                $key = ['category_id' => $categoryId, 'document_id' => $documentId];

                if (DB::table('category_documents')->where($key)->exists()) {
                    DB::table('category_documents')->where($key)->update($values);
                } else {
                    DB::table('category_documents')->insert($key + $values + ['created_at' => now()]);
                }
            }
        }

        $this->command->info('Plot documents attached to ' . $categoryIds->count() . ' categories.');
    }

    protected function documentId(string $name): int
    {
        $row = DB::table('documents')->where('name', $name)->first();

        if ($row) {
            return (int) $row->id;
        }

        return (int) DB::table('documents')->insertGetId([
            'name' => $name,
            'type' => self::FILE_TYPES,
            'is_delete' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
