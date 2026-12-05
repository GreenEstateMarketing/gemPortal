<?php

namespace Botble\RealEstate\Supports;

/**
 * Registry of admin-togglable feature flags, each backed by a row in the
 * core settings table (key "feature_flag_<key>") rather than a dedicated
 * migration/model. Adding a new flag later is just adding one entry to
 * all() - the Feature Flags admin screen and this helper both read from it.
 */
class FeatureFlag
{
    const PROPERTY_WIZARD_EDIT_AFTER_APPROVAL = 'property_wizard_edit_after_approval';

    const WIZARD_DESCRIPTION_EDITABLE = 'wizard_description_editable';

    const PROPERTY_CATEGORIES_ADMIN = 'property_categories_admin';

    const PROPERTY_FEATURES_ADMIN = 'property_features_admin';

    public static function all(): array
    {
        return [
            self::PROPERTY_WIZARD_EDIT_AFTER_APPROVAL => [
                'name' => 'Allow agents & admins to edit property details after approval',
                'description' => 'When enabled, agents and admins can keep editing an approved property listing. Members remain locked out regardless of this setting.',
            ],
            self::WIZARD_DESCRIPTION_EDITABLE => [
                'name' => 'Allow editing the auto-generated property description',
                'description' => "When enabled, the wizard's Description field stays editable after being filled from the category template. When off, it remains auto-generated and read-only (current behaviour).",
            ],
            self::PROPERTY_CATEGORIES_ADMIN => [
                'name' => 'Show the legacy property Categories admin screen',
                'description' => 'Property categories are now fixed in code (SCRUM-116) and each one is linked to its detail-field set by a code. Keep this off; turning it on re-exposes the old add/edit screen, and renaming or adding categories there will not give them detail fields.',
            ],
            self::PROPERTY_FEATURES_ADMIN => [
                'name' => 'Show the legacy property Features admin screen',
                'description' => 'Amenities are now collected as per-type property details (SCRUM-116). Keep this off; turning it on re-exposes the old Features list, which the wizard no longer uses.',
            ],
        ];
    }

    public static function enabled(string $key): bool
    {
        return (bool) setting('feature_flag_' . $key, false);
    }
}
