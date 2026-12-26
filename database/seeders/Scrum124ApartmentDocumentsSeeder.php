<?php

namespace Database\Seeders;

use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;

/**
 * SCRUM-124 - Apartment Building and Apartment Unit in Apartment Building ask
 * for the same documents as a Residential House in Documents & Media:
 * Ownership (required), Physical Possession, Building Approval, Building
 * Completion, Building Plans & Drawings and Other.
 *
 * Re-runnable, like Scrum122HouseDocumentsSeeder:
 *   php artisan db:seed --class='Database\Seeders\Scrum124ApartmentDocumentsSeeder'
 */
class Scrum124ApartmentDocumentsSeeder extends Scrum122HouseDocumentsSeeder
{
    public function run()
    {
        foreach (TypeSchemas::GROUPS['APARTMENTS'] as $code) {
            $this->attachHouseDocuments($code);
        }
    }
}
