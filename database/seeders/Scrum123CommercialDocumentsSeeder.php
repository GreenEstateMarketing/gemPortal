<?php

namespace Database\Seeders;

use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;

/**
 * SCRUM-123 - the Commercial Property types (Commercial Building, Commercial
 * Unit, Office, Apartment) ask for the same documents as a Residential House
 * in Documents & Media: Ownership (required), Physical Possession, Building
 * Approval, Building Completion, Building Plans & Drawings and Other.
 *
 * Re-runnable, like Scrum122HouseDocumentsSeeder:
 *   php artisan db:seed --class='Database\Seeders\Scrum123CommercialDocumentsSeeder'
 */
class Scrum123CommercialDocumentsSeeder extends Scrum122HouseDocumentsSeeder
{
    public function run()
    {
        foreach (array_intersect(TypeSchemas::GROUPS['COMMERCIAL'], TypeSchemas::WIZARD_CODES) as $code) {
            $this->attachHouseDocuments($code);
        }
    }
}
