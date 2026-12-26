<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

/**
 * SCRUM-122 - the documents the Residential House form asks for in
 * Documents & Media, grouped by heading as in the mockup ("2. House
 * Documents"). Only Ownership is required.
 *
 * Re-runnable, like Scrum119PlotDocumentsSeeder (whose documentId() it
 * reuses): documents are matched by name, so Ownership / Physical
 * Possession / Other are the same document types the Plot forms use. Any
 * other document left on House (the old "OneMore" test link) is removed.
 *   php artisan db:seed --class='Database\Seeders\Scrum122HouseDocumentsSeeder'
 */
class Scrum122HouseDocumentsSeeder extends Scrum119PlotDocumentsSeeder
{
    /** [document name, heading, sub heading, required], in display order. */
    protected const HOUSE_DOCUMENTS = [
        ['Ownership Documents', 'Ownership Documents', 'Allotment / Transfer Letter / Fard-e-Malkiat / Registry / Mutation', true],
        ['Physical Possession Documents', 'Physical Possession', 'Possession Certificate / Letter / Site Plan', false],
        ['Building Approval Letter', 'Building Approval Letter', 'Building Approval Letter', false],
        ['Building Completion Certificate', 'Building Completion Certificate/ Letter', 'Building Completion Certificate/ Letter', false],
        ['Building Plans & Drawings', 'Building Plans & Drawings', 'Architecture / Structure / MEP Plan', false],
        ['Other Property Documents', 'Other Property Documents', 'Other Property Documents', false],
    ];

    public function run()
    {
        $this->attachHouseDocuments('HOUSE');
    }

    /**
     * Give the category with this code exactly the HOUSE_DOCUMENTS (SCRUM-123
     * reuses it for the Commercial Property types).
     */
    protected function attachHouseDocuments(string $code): void
    {
        $categoryId = DB::table('re_categories')->where('code', $code)->value('id');

        if (! $categoryId) {
            $this->command->warn('No ' . $code . ' category found.');

            return;
        }

        $documentIds = [];

        foreach (self::HOUSE_DOCUMENTS as [$name, $heading, $subHeading, $required]) {
            $documentId = $this->documentId($name);
            $documentIds[] = $documentId;

            $key = ['category_id' => $categoryId, 'document_id' => $documentId];
            $values = [
                'heading' => $heading,
                'sub_heading' => $subHeading,
                'required' => $required,
                'updated_at' => now(),
            ];

            if (DB::table('category_documents')->where($key)->exists()) {
                DB::table('category_documents')->where($key)->update($values);
            } else {
                DB::table('category_documents')->insert($key + $values + ['created_at' => now()]);
            }
        }

        $removed = DB::table('category_documents')
            ->where('category_id', $categoryId)
            ->whereNotIn('document_id', $documentIds)
            ->delete();

        $this->command->info($code . ': documents attached (' . count($documentIds) . '), ' . $removed . ' old link(s) removed.');
    }
}
