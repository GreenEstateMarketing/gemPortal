<?php

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Career\Repositories\Interfaces\CareerInterface;
use Botble\Location\Models\City;
use Botble\RealEstate\Enums\ModerationStatusEnum;
use Botble\RealEstate\Enums\ProjectStatusEnum;
use Botble\RealEstate\Enums\PropertyStatusEnum;
use Botble\RealEstate\Repositories\Interfaces\ProjectInterface;
use Botble\RealEstate\Repositories\Interfaces\PropertyInterface;
use Botble\Theme\Events\RenderingSiteMapEvent;
use Theme\FlexHome\Http\Requests\CityRequest;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Models\Category;

app()->booted(function () {
    if (is_plugin_active('location')) {
        app('migrator')->path(__DIR__ . '/../database/migrations');
    }
});

register_page_template([
    'realscouthomepage' => __('RealScout Home Page'),
    'homepagenew' => __('Home Page New'),
]);
register_page_template([
    'homepage' => __('Homepage'),
]);
register_page_template([
    'legal' => __('Legal Page (Home Page Design)'),
]);

register_sidebar([
    'id' => 'footer_sidebar',
    'name' => __('Footer sidebar'),
    'description' => __('Footer sidebar for Flex Home theme'),
]);

if (is_plugin_active('real-estate')) {
    add_shortcode('featured-projects', __('Featured projects'), __('Featured projects'), function () {
        return Theme::partial('short-codes.featured-projects');
    });

    add_shortcode('projects-by-locations', __('Projects by locations'), __('Projects by locations'), function () {
        return Theme::partial('short-codes.projects-by-locations');
    });

    add_shortcode('properties-by-locations', __('Properties by locations'), __('Properties by locations'), function () {
        return Theme::partial('short-codes.properties-by-locations');
    });

    add_shortcode('properties-for-sale', __('Properties for sale'), __('Properties for sale'), function () {
        return Theme::partial('short-codes.properties-for-sale');
    });

    add_shortcode('properties-for-rent', __('Properties for rent'), __('Properties for rent'), function () {
        return Theme::partial('short-codes.properties-for-rent');
    });
}

if (is_plugin_active('blog')) {
    add_shortcode('latest-news', __('Latest news'), __('Latest news'), function () {
        return Theme::partial('short-codes.latest-news');
    });
}

add_shortcode('gem-privacy-policy', __('GREEN PROPERTIES Privacy Policy'), __('Renders the GREEN PROPERTIES privacy policy content, styled to match the home page design.'), function () {
    return Theme::partial('home-page-new/privacy-policy');
});

add_shortcode('gem-faq', __('GREEN PROPERTIES FAQ'), __('Renders the GREEN PROPERTIES frequently asked questions, styled to match the home page design.'), function () {
    return Theme::partial('home-page-new/faq');
});

add_shortcode('gem-shipping-policy', __('GREEN PROPERTIES Shipping/Delivery Policy'), __('Renders the GREEN PROPERTIES shipping/delivery policy content, styled to match the home page design.'), function () {
    return Theme::partial('home-page-new/shipping-policy');
});

add_shortcode('gem-disclaimer', __('GREEN PROPERTIES Disclaimer'), __('Renders the GREEN PROPERTIES disclaimer content, styled to match the home page design.'), function () {
    return Theme::partial('home-page-new/disclaimer');
});

add_shortcode('gem-about-us', __('GREEN PROPERTIES About Us'), __('Renders the GREEN PROPERTIES About Us content, styled to match the home page design.'), function () {
    return Theme::partial('home-page-new/about-us-page');
});

theme_option()
    ->setField([
        'id' => 'copyright',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'text',
        'label' => __('Copyright'),
        'attributes' => [
            'name' => 'copyright',
            'value' => '© 2020 Botble Technologies. All right reserved.',
            'options' => [
                'class' => 'form-control',
                'placeholder' => __('Change copyright'),
                'data-counter' => 250,
            ],
        ],
        'helper' => __('Copyright on footer of site'),
    ])
    ->setField([
        'id' => 'primary_font',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'googleFonts',
        'label' => __('Primary font'),
        'attributes' => [
            'name' => 'primary_font',
            'value' => 'Nunito Sans',
        ],
    ])
    ->setField([
        'id' => 'primary_color',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'customColor',
        'label' => __('Primary color'),
        'attributes' => [
            'name' => 'primary_color',
            'value' => '#1d5f6f',
        ],
    ])
    ->setField([
        'id' => 'primary_color_hover',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'customColor',
        'label' => __('Hover primary color'),
        'attributes' => [
            'name' => 'primary_color_hover',
            'value' => '#063a5d',
        ],
    ])
    ->setField([
        'id' => 'about-us',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'textarea',
        'label' => __('About us'),
        'attributes' => [
            'name' => 'about-us',
            'value' => null,
            'options' => [
                'class' => 'form-control',
            ],
        ],
    ])
    ->setField([
        'id' => 'hotline',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'text',
        'label' => __('Hotline'),
        'attributes' => [
            'name' => 'hotline',
            'value' => null,
            'options' => [
                'class' => 'form-control',
                'placeholder' => 'Hotline',
                'data-counter' => 30,
            ],
        ],
    ])
    ->setField([
        'id' => 'address',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'text',
        'label' => __('Address'),
        'attributes' => [
            'name' => 'address',
            'value' => null,
            'options' => [
                'class' => 'form-control',
                'placeholder' => 'Address',
                'data-counter' => 120,
            ],
        ],
    ])
    ->setField([
        'id' => 'email',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'email',
        'label' => __('Email'),
        'attributes' => [
            'name' => 'email',
            'value' => null,
            'options' => [
                'class' => 'form-control',
                'placeholder' => 'Email',
                'data-counter' => 120,
            ],
        ],
    ])
    ->setField([
        'id' => 'enable_sticky_header',
        'section_id' => 'opt-text-subsection-general',
        'type' => 'select',
        'label' => __('Enable sticky header?'),
        'attributes' => [
            'name' => 'enable_sticky_header',
            'list' => [
                'yes' => trans('core/base::base.yes'),
                'no' => trans('core/base::base.no'),
            ],
            'value' => 'yes',
            'options' => [
                'class' => 'form-control',
            ],
        ],
    ])
    ->setSection([
        'title' => __('Social'),
        'desc' => __('Social links'),
        'id' => 'opt-text-subsection-social',
        'subsection' => true,
        'icon' => 'fa fa-share-alt',
    ])
    ->setField([
        'id' => 'facebook',
        'section_id' => 'opt-text-subsection-social',
        'type' => 'text',
        'label' => 'Facebook',
        'attributes' => [
            'name' => 'facebook',
            'value' => null,
            'options' => [
                'class' => 'form-control',
            ],
        ],
    ])
    ->setField([
        'id' => 'linkedin',
        'section_id' => 'opt-text-subsection-social',
        'type' => 'text',
        'label' => 'Linkedin',
        'attributes' => [
            'name' => 'linkedin',
            'value' => null,
            'options' => [
                'class' => 'form-control',
            ],
        ],
    ])
    ->setField([
        'id' => 'twitter',
        'section_id' => 'opt-text-subsection-social',
        'type' => 'text',
        'label' => 'Twitter',
        'attributes' => [
            'name' => 'twitter',
            'value' => null,
            'options' => [
                'class' => 'form-control',
            ],
        ],
    ])
    ->setField([
        'id' => 'youtube',
        'section_id' => 'opt-text-subsection-social',
        'type' => 'text',
        'label' => 'Youtube',
        'attributes' => [
            'name' => 'youtube',
            'value' => null,
            'options' => [
                'class' => 'form-control',
            ],
        ],
    ])
    ->setSection([
        'title' => __('Content'),
        'desc' => __('Theme options for content'),
        'id' => 'opt-text-subsection-homepage',
        'subsection' => true,
        'icon' => 'fa fa-edit',
        'fields' => [
            [
                'id' => 'number_of_featured_projects',
                'type' => 'number',
                'label' => __('Number of featured projects on homepage'),
                'attributes' => [
                    'name' => 'number_of_featured_projects',
                    'value' => 4,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'number_of_featured_cities',
                'type' => 'number',
                'label' => __('Number of featured cities on homepage'),
                'attributes' => [
                    'name' => 'number_of_featured_cities',
                    'value' => 10,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'number_of_properties_for_sale',
                'type' => 'number',
                'label' => __('Number of properties for sale on homepage'),
                'attributes' => [
                    'name' => 'number_of_properties_for_sale',
                    'value' => 8,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'number_of_properties_for_rent',
                'type' => 'number',
                'label' => __('Number of properties for rent on homepage'),
                'attributes' => [
                    'name' => 'number_of_properties_for_rent',
                    'value' => 8,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'number_of_projects_per_page',
                'type' => 'number',
                'label' => __('Number of projects per page'),
                'attributes' => [
                    'name' => 'number_of_projects_per_page',
                    'value' => 12,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'number_of_properties_per_page',
                'type' => 'number',
                'label' => __('Number of properties per page'),
                'attributes' => [
                    'name' => 'number_of_properties_per_page',
                    'value' => 12,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'number_of_related_projects',
                'type' => 'number',
                'label' => __('Number of related projects'),
                'attributes' => [
                    'name' => 'number_of_related_projects',
                    'value' => 8,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'number_of_related_properties',
                'type' => 'number',
                'label' => __('Number of related properties'),
                'attributes' => [
                    'name' => 'number_of_related_properties',
                    'value' => 8,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'home_banner_description',
                'type' => 'text',
                'label' => __('The description for banner search block'),
                'attributes' => [
                    'name' => 'home_banner_description',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'home_banner',
                'type' => 'mediaImage',
                'label' => __('Top banner homepage'),
                'attributes' => [
                    'name' => 'home_banner',
                    'value' => null,
                ],
            ],
            [
                'id' => 'home_project_description',
                'type' => 'textarea',
                'label' => __('The description for projects block'),
                'attributes' => [
                    'name' => 'home_project_description',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'properties_description',
                'type' => 'textarea',
                'label' => __('The description for properties block'),
                'attributes' => [
                    'name' => 'properties_description',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'home_description_for_projects_by_locations',
                'type' => 'textarea',
                'label' => __('The description for projects by locations block'),
                'attributes' => [
                    'name' => 'home_description_for_projects_by_locations',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'home_description_for_properties_by_locations',
                'type' => 'textarea',
                'label' => __('The description for properties by locations block'),
                'attributes' => [
                    'name' => 'home_description_for_properties_by_locations',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'home_description_for_properties_for_sale',
                'type' => 'textarea',
                'label' => __('The description for properties for sale block'),
                'attributes' => [
                    'name' => 'home_description_for_properties_for_sale',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'home_description_for_properties_for_rent',
                'type' => 'textarea',
                'label' => __('The description for properties for rent block'),
                'attributes' => [
                    'name' => 'home_description_for_properties_for_rent',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
            [
                'id' => 'home_description_for_news',
                'type' => 'textarea',
                'label' => __('The description for news block'),
                'attributes' => [
                    'name' => 'home_description_for_news',
                    'value' => null,
                    'options' => [
                        'class' => 'form-control',
                    ],
                ],
            ],
        ],
    ]);

Event::listen(RenderingSiteMapEvent::class, function () {

    if (is_plugin_active('real-estate')) {
        $projects = app(ProjectInterface::class)->advancedGet([
            'condition' => [
                ['re_projects.status', 'NOT_IN', [ProjectStatusEnum::NOT_AVAILABLE]],
            ],
            'with' => ['slugable'],
        ]);

        SiteMapManager::add(route('public.projects'), '2019-12-09 00:00:00', '0.4', 'monthly');

        foreach ($projects as $project) {
            SiteMapManager::add($project->url, $project->updated_at, '0.8');
        }

        $properties = app(PropertyInterface::class)->advancedGet([
            'condition' => [
                ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                're_properties.is_deleted' => 0,
                ['re_properties.date_published', '>=', \Botble\RealEstate\Models\Property::publishWindowCutoff()],
            ],
            'with' => ['slugable'],
        ]);

        SiteMapManager::add(route('public.properties'), '2010-11-25 00:00:00', '0.4', 'monthly');

        foreach ($properties as $property) {
            SiteMapManager::add($property->url, $property->updated_at, '0.8');
        }
    }

    if (is_plugin_active('career')) {
        $careers = app(CareerInterface::class)->allBy(['status' => BaseStatusEnum::PUBLISHED]);

        SiteMapManager::add(route('public.careers'), '2010-11-25 00:00:00', '0.4', 'monthly');

        foreach ($careers as $career) {
            SiteMapManager::add($career->url, $career->updated_at, '0.6');
        }
    }

});

add_action('init', function () {
    config([
        'filesystems.disks.public.root' => public_path('storage'),
        'filesystems.disks.public.url' => str_replace('/index.php', '', url('storage')),
    ]);
}, 124);

RvMedia::addSize('small', 410, 270);

add_filter(BASE_FILTER_BEFORE_RENDER_FORM, 'add_addition_fields_into_form', 127, 2);

/**
 * @param \Botble\Base\Forms\FormAbstract $form
 * @param $data
 * @throws \Illuminate\Contracts\Filesystem\FileNotFoundException
 */
function add_addition_fields_into_form($form, $data)
{
    if (get_class($data) == City::class) {
        $form
            ->setValidatorClass(CityRequest::class)
            ->addAfter('name', 'slug', 'text', [
                'label' => __('Slug'),
                'label_attr' => ['class' => 'control-label required'],
                'attr' => [
                    'placeholder' => __('Slug'),
                    'data-counter' => 120,
                ],
            ])
            ->addAfter('country_id', 'is_featured', 'onOff', [
                'label' => trans('core/base::forms.is_featured'),
                'label_attr' => ['class' => 'control-label'],
                'default_value' => false,
            ])
            ->addAfter('status', 'image', 'mediaImage', [
                'label' => trans('core/base::forms.image'),
                'label_attr' => ['class' => 'control-label'],
            ]);
    }
}

add_action(BASE_ACTION_AFTER_CREATE_CONTENT, 'save_addition_city_fields', 230, 3);
add_action(BASE_ACTION_AFTER_UPDATE_CONTENT, 'save_addition_city_fields', 230, 3);

/**
 * @param string $type
 * @param Request $request
 * @param City $object
 * @throws \Illuminate\Contracts\Filesystem\FileNotFoundException
 */
function save_addition_city_fields($type, $request, $object)
{
    if (is_plugin_active('location') && in_array($type, [CITY_MODULE_SCREEN_NAME])) {
        $object->slug = $request->input('slug');
        $object->is_featured = $request->input('is_featured');
        $object->image = $request->input('image');
        $object->save();
    }
}

if (is_plugin_active('contact')) {
    add_filter(CONTACT_FORM_TEMPLATE_VIEW, function () {
        return Theme::getThemeNamespace() . '::partials.short-codes.contact-form';
    }, 120);
}

add_shortcode('google-map', __('Google map'), __('Custom map'), function ($shortCode) {
    return Theme::partial('short-codes.google-map', ['address' => $shortCode->content]);
});

add_shortcode('youtube-video', __('Youtube video'), __('Add youtube video'), function ($shortCode) {
    return Theme::partial('short-codes.youtube', ['url' => $shortCode->content]);
});

shortcode()->setAdminConfig('google-map', Theme::partial('short-codes.google-map-admin-config'));
shortcode()->setAdminConfig('youtube-video', Theme::partial('short-codes.youtube-admin-config'));

function hex_to_rgba(string $color, $opacity = 1)
{
    list($r, $g, $b) = sscanf($color, "#%02x%02x%02x");
    return 'rgba(' . $r . ',' . $g . ',' . ($b === null ? 0 : $b) . ', ' . $opacity . ')';
}
function getPriceLists($multiples = '5', $limit = '11')
{
    static $memo = [];
    $key = $multiples . '|' . $limit;

    if (isset($memo[$key])) {
        return $memo[$key];
    }

    $html = '';
    $j = 0;
    for ($i = 5000000; $i <= 1000000000; $i = $i + 500000) {
        if ($j < $limit) {
            $html .= '<li class="price-li-item" data-value="' . $i . '">' . formatPrice($i) . '</li>';
        } else {
            break;
        }
        $j++;

    }

    return $memo[$key] = $html;
}

function formatPrice($number) {
    if ($number >= 1000000) {
        return round($number / 1000000, 1) . 'M';
    }
    return number_format($number);
}
function getPrices($multiples = '5', $limit = '11')
{
    $html = [];
    $j = 0;
    for ($i = 5000000; $i <= 1000000000; $i = $i + 500000) {
        if ($j < $limit) {
            //$//aMemberships[] = array($aMemb['ID'] => $aMemb['Name']);
            $html[$i] = formatPrice($i);
        } else {
            break;
        }
        $j++;

    }
    return $html;
}
function getLandAreaUnits($area = '', $unit = '')
{
    $default = area_unit();
    $marla_unit = setting('real_estate_sqaure_feet_unit_to_marla');
    $square_meter_unit = setting('real_estate_sqaure_feet_unit_to_square_meter');
    //squara feet //square meter //marla
    $marla = 0;
    $square_meter = 0;
    $square_feet = 0;
    $yards = 0;
    $kanal = 0;
    $html = '<ul>';
    if ($area == '') {
        $area = 0;
    }

    $current = 'bold';
    switch ($unit) {
        case 'ft²':
            if ($area > 0) {
                $marla = round($area / $marla_unit, 2);
                $square_meter = round($area / $square_meter_unit, 2);
                $square_feet = $area;
                $yards = round($area / 9, 2);
                $kanal = round($area / 4500, 2);
                ;
            }
            $html .= "<li class='" . $current . "'>" . $square_feet . " Square Feet</li>";
            $html .= "<li>" . $square_meter . " Square Meter</li>";
            $html .= "<li>" . $yards . " Yards</li>";
            $html .= "<li>" . $marla . " Marla</li>";
            $html .= "<li>" . $kanal . " Kanal</li>";
            break;
        case 'm²':
            if ($area > 0) {
                $marla = round($area / 20.90, 2); //meed to add in db settings table admin side later
                $square_meter = $area;
                $square_feet = round($area * 10.764, 2);
                $yards = round($area * 1.196, 2);
                $kanal = round($area / 418.06, 2);
                ;
            }
            $html .= "<li>" . $square_feet . " Square Feet</li>";
            $html .= "<li class='" . $current . "'>" . $square_meter . " Square Meters</li>";
            $html .= "<li>" . $yards . " Yards</li>";
            $html .= "<li>" . $marla . " Marla</li>";
            $html .= "<li>" . $kanal . " Kanal</li>";
            // $html.="<li>".$square_feet." m²</li>";
            break;
        case 'marla':
            if ($area > 0) {
                $marla = $area; //meed to add in db settings table admin side later
                $square_meter = round($area * 20.90, 2);
                $square_feet = round($area * 225, 2);
                $yards = round($area * 25, 2);
                $kanal = round($area / 20, 2);
            }
            $html .= "<li>" . $square_feet . " Square Feet</li>";
            $html .= "<li>" . $square_meter . " Square Meters</li>";
            $html .= "<li class='" . $current . "'>" . $yards . " Yards</li>";
            $html .= "<li class='" . $current . "'>" . $marla . " Marla</li>";
            $html .= "<li class='" . $current . "'>" . $kanal . " Kanal</li>";
            break;
        case 'yards':
            if ($area > 0) {
                $yards = $area; //meed to add in db settings table admin side later
                $square_meter = round($area / 1.196, 2);
                $square_feet = setting('real_estate_yards_to_sq_ft') * $area;
                $kanal = round($area / 25, 2);
                $marla = round($area / 25, 2);
            }
            $html .= "<li>" . $square_feet . " Square Feet</li>";
            $html .= "<li>" . $square_meter . " Square Meters</li>";
            ;
            $html .= "<li class='" . $current . "'>" . $yards . " Yards</li>";
            $html .= "<li class='" . $current . "'>" . $marla . " Marla</li>";
            $html .= "<li class='" . $current . "'>" . $kanal . " Kanal</li>";
            break;
        case 'kanal':
            if ($area > 0) {
                $yards = round($area * 500, 2);//meed to add in db settings table admin side later
                $square_meter = round($area * 418.06, 2);
                $square_feet = setting('real_estate_kanal_to_sq_ft') * $area;
                $kanal = $area;
                $marla = round($area * 20, 2);
            }
            $html .= "<li>" . $square_feet . " Square Feet</li>";
            $html .= "<li>" . $square_meter . " Square Meters</li>";
            $html .= "<li class='" . $current . "'>" . $yards . " Yards</li>";
            $html .= "<li class='" . $current . "'>" . $marla . " Marla</li>";
            $html .= "<li class='" . $current . "'>" . $kanal . " Kanal</li>";
            break;

    }
    $html .= '</ul>';
    return $html;

}
function no_of_listings($id)
{
    return Account::join('re_properties', 're_accounts.id', '=', 're_properties.author_id')->where('re_properties.moderation_status', '=',ModerationStatusEnum::APPROVED)->where('re_properties.is_deleted', 0)->where('re_properties.date_published', '>=', \Botble\RealEstate\Models\Property::publishWindowCutoff())->where('re_accounts.id', $id)->count('re_properties.id');
}
function getDefaultAreaByUnit($area = '', $unit = '')
{
    $default = area_unit();
    $marla_unit = setting('real_estate_sqaure_feet_unit_to_marla');
    $square_meter_unit = setting('real_estate_sqaure_feet_unit_to_square_meter');
    //squara feet //square meter //marla
    $marla = 0;
    $square_meter = 0;
    $square_feet = 0;
    if ($area == '') {
        $area = 0;
    }

    $current = 'bold';
    switch ($unit) {
        case 'ft²':
            if ($area > 0) {
                $square_feet = $area;
            }
            return $square_feet;
            break;
        case 'm²':
            if ($area > 0) {

                $square_meter = round($area / $square_meter_unit, 2);

            }
            return $square_meter;
            break;
        case 'marla':
            if ($area > 0) {
                $marla = round($area / $marla_unit, 2);
                ; //meed to add in db settings table admin side later

            }
            return $marla;
            break;
        case 'yards':
            if ($area > 0) {
                // getSqFeet() converts yards -> sq ft by multiplying by this
                // same setting, so converting back must divide by it, not
                // multiply again.
                $yards = round($area / setting('real_estate_yards_to_sq_ft'), 2);

            }
            return $yards;
            break;
        case 'kanal':
            if ($area > 0) {
                // Same fix as yards above - was dividing the setting by the
                // area (backwards) instead of the area by the setting.
                $kanal = round($area / setting('real_estate_kanal_to_sq_ft'), 2);

            }
            return $kanal;
            break;

    }
}

function getDefaultAreaUnit(){
    return area_unit();
}

function getDefaultAreaByUnitForNextPage(){
    $unit = area_unit();
    
    switch($unit){
        case 'm²':
            return 'Square meter';
        case 'ft²':
            return 'Square feet';
        case 'marla':
            return 'Marla';
        case 'yards':
            return 'Yards';
        case 'kanal':
            return 'Kanal';
        default:
            break;
    }
}

function getAreaLists()
{
    $current = area_unit();

    switch($current) {
        case 'ft²':
            return ['459', '684', '1125', '1800', '2250', '3375', '4500', '6750', '9000', '11250'];

        case 'm²':
            return ['42', '63', '105', '168', '210', '314', '419', '628', '837', '1046'];

        case 'yards':
            return ['51', '76', '126', '201', '252', '376', '502', '752', '1002', '1252'];
        
        case 'marla':
            return ['3', '4', '6', '9', '11', '16', '21', '31', '41', '51'];
        
        case 'kanal':
            return ['0.15', '0.2', '0.3', '0.45', '0.55', '0.8', '1.05', '1.55', '2.05', '2.55'];

        default:
            break;
    }
}
/**
 * Property categories (platform/plugins/real-estate's re_categories table)
 * have no image column/relation, and there's no admin UI to upload one per
 * category. Since categories are managed dynamically (admins can add/rename
 * them any time), a fixed local image per category isn't practical either -
 * this fetches a matching stock photo from Pixabay's free API by category
 * name instead, caching the result so a repeat visit / another category
 * card with the same name doesn't re-hit the API.
 *
 * Requires PIXABAY_API_KEY in .env (config('services.pixabay.key')) - get a
 * free key at https://pixabay.com/api/docs/. Returns null (caller should
 * fall back to a local placeholder image) if the key isn't set, the request
 * fails, or nothing matches - never throws, so a Pixabay outage can't break
 * the homepage.
 *
 * @param string $categoryName
 * @return string|null
 */
function getCategoryImageUrlFromPixabay(string $categoryName): ?string
{
    $apiKey = config('services.pixabay.key');

    if (!$apiKey) {
        return null;
    }

    $cacheKey = 'pixabay_category_image:' . Str::slug($categoryName);

    return Cache::remember($cacheKey, now()->addDays(7), function () use ($apiKey, $categoryName) {
        try {
            $response = Http::timeout(3)->get('https://pixabay.com/api/', [
                'key' => $apiKey,
                'q' => $categoryName . ' real estate property',
                'image_type' => 'photo',
                'orientation' => 'horizontal',
                'category' => 'buildings',
                'safesearch' => 'true',
                'per_page' => 3,
            ]);

            if (!$response->successful()) {
                return null;
            }

            return $response->json('hits.0.webformatURL');
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    });
}

function CurrentCurrency()
{
    // The visitor's own currency (cookie / location / admin default), not the
    // admin default from the database - see CurrencySupport. Memoised per
    // request inside CurrencySupport.
    return get_application_currency();
}
function getParentCategory($id)
{
    $res = Category::where('id', $id)->get();
    if (count($res) > 0)
        return $res[0]->parent_id;
    else
        return 0;
}

if (! function_exists('theme_image_url')) {
    /**
     * URL for a theme image that prefers its compressed .webp copy.
     *
     * Pass the original path ('images/agents-hero-bg.png'): if a .webp file
     * with the same name sits next to it, that URL is returned, otherwise
     * the original. Originals are kept, so a missing .webp can never break
     * an image - it just falls back.
     */
    function theme_image_url(string $path): string
    {
        $webp = preg_replace('/\.(png|jpe?g)$/i', '.webp', $path);

        if ($webp !== $path && file_exists(public_path('themes/real-scout/' . $webp))) {
            return \Theme::asset()->url($webp);
        }

        return \Theme::asset()->url($path);
    }
}

if (! function_exists('theme_search_category_tree')) {
    /**
     * Parent categories, each with its sub-categories, for the search bar's
     * Property Type and Project Type pickers. Both pickers used to re-query
     * the tree (1 + N queries each) on every page with a search bar.
     *
     * Cached until a category is saved or deleted - the cache is cleared
     * by RealEstateServiceProvider::registerPublicCacheInvalidation().
     * Same rows, columns and order as the old allBy()/pluck() calls.
     */
    function theme_search_category_tree(): array
    {
        // Cached in English and translated per visitor after reading, so one
        // cache entry serves every locale.
        $tree = \Illuminate\Support\Facades\Cache::remember('search_bar_category_tree_v1', now()->addDay(), fn () => db_untranslated(function () {
            $repository = app(\Botble\RealEstate\Repositories\Interfaces\CategoryInterface::class);
            $columns = ['id', 'name', 'parent_id', 'for_sale', 'for_rent'];
            $toPlain = function ($category) {
                return (object) [
                    'id' => $category->id,
                    'name' => $category->name,
                    'for_sale' => (bool) $category->for_sale,
                    'for_rent' => (bool) $category->for_rent,
                ];
            };

            $tree = [];
            foreach ($repository->allBy(['parent_id' => 0], [], $columns) as $parent) {
                $node = $toPlain($parent);
                $node->children = $repository->allBy(['parent_id' => $parent->id], [], $columns)
                    ->map($toPlain)
                    ->all();
                $tree[] = $node;
            }

            return $tree;
        }));

        $translate = function ($node) {
            $node = clone $node;
            $node->name = db_trans($node->name);

            return $node;
        };

        return array_map(function ($parent) use ($translate) {
            $parent = $translate($parent);
            $parent->children = array_map($translate, $parent->children ?? []);

            return $parent;
        }, $tree);
    }
}

if (! function_exists('theme_search_cities')) {
    /**
     * Published cities of a country, labelled "City (State)", for the search
     * bar's city dropdown. Cached per country until a city or state is saved
     * or deleted (the version key is bumped by RealEstateServiceProvider).
     */
    function theme_search_cities($countryId): array
    {
        $version = \Illuminate\Support\Facades\Cache::get('search_bar_cities_version', 1);

        // City and state names are cached in English and translated (and
        // the label built) per visitor after reading.
        $cities = \Illuminate\Support\Facades\Cache::remember('search_bar_cities_v2:' . $version . ':' . $countryId, now()->addDay(), fn () => db_untranslated(function () use ($countryId) {
            return app(\Botble\Location\Repositories\Interfaces\CityInterface::class)->allBy(
                ['status' => \Botble\Base\Enums\BaseStatusEnum::PUBLISHED, 'country_id' => $countryId],
                ['state', 'country'],
                ['cities.name', 'cities.state_id', 'cities.country_id', 'cities.id'],
            )->map(function ($city) {
                return (object) [
                    'id' => $city->id,
                    'city' => $city->name,
                    'state' => $city->state->name,
                ];
            })->all();
        }));

        return array_map(function ($city) {
            $state = $city->state ? db_trans($city->state) : null;

            return (object) [
                'id' => $city->id,
                'label' => db_trans($city->city) . ($state ? ' (' . $state . ')' : ''),
            ];
        }, $cities);
    }
}

if (! function_exists('gem_search_price_options')) {
    /**
     * Min/Max Price presets for the property search (home card and
     * /properties bar), in the visitor's display currency: value => label.
     * USD steps x the current exchange rate, rounded to two significant
     * figures so they read as round numbers ("PKR 14M"). Both pages use
     * this so a home-page search arrives on /properties preselected.
     */
    function gem_search_price_options(): array
    {
        $currency = function_exists('get_application_currency') ? get_application_currency() : null;
        $currencyTitle = $currency ? $currency->title : '';
        $rate = function_exists('get_current_exchange_rate') ? get_current_exchange_rate() : 1;

        $steps = [];
        foreach ([100, 250, 500, 1000, 2500, 5000, 10000, 25000, 50000, 100000, 250000, 500000, 1000000, 2500000, 5000000] as $usd) {
            $value = $usd * $rate;
            $magnitude = 10 ** max(0, (int) floor(log10($value)) - 1);
            $steps[] = (int) (round($value / $magnitude) * $magnitude);
        }

        $options = [];
        foreach (array_unique($steps) as $value) {
            $label = trim($currencyTitle . ' ' . number_format($value));
            foreach ([1e9 => 'B', 1e6 => 'M', 1e3 => 'K'] as $size => $suffix) {
                if ($value >= $size) {
                    // ":nK" / ":nM" / ":nB" - Urdu reads them as ہزار / ملین / ارب.
                    $label = trim($currencyTitle . ' ' . __(':n' . $suffix, ['n' => rtrim(rtrim(number_format($value / $size, 1), '0'), '.')]));
                    break;
                }
            }
            $options[$value] = $label;
        }

        return $options;
    }
}

if (! function_exists('gem_search_room_options')) {
    /** Beds / Baths options for the property search: '1' => '1 Bed', ..., '5' => '5+ Beds' (5 = "5 or more"). */
    function gem_search_room_options(string $kind = 'bed'): array
    {
        $options = [];
        foreach (['1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5+'] as $value => $count) {
            $options[$value] = $count . ' ' . ($kind === 'bath'
                ? ($value === '1' ? __('Bath') : __('Baths'))
                : ($value === '1' ? __('Bed') : __('Beds')));
        }

        return $options;
    }
}
