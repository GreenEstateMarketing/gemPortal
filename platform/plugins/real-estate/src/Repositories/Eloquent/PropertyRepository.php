<?php

namespace Botble\RealEstate\Repositories\Eloquent;

use Botble\RealEstate\Enums\ModerationStatusEnum;
use Botble\RealEstate\Enums\PropertyStatusEnum;
use Botble\RealEstate\Enums\PropertyTypeEnum;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Repositories\Interfaces\PropertyInterface;
use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;
use Botble\RealEstate\Supports\PropertyAttributes\SearchFilters;
use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;
use Botble\Support\Repositories\Eloquent\RepositoriesAbstract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use DB;

class PropertyRepository extends RepositoriesAbstract implements PropertyInterface
{
    /**
     * {@inheritdoc}
     */
    public function getRelatedProperties($filters = [], $limit = 4)
    {

        $this->model = $this->originalModel;
        $this->model = $this->model->where('id', '<>', $filters['property_id']);
        $this->model = $this->model->where('category_id', '=', $filters['category_id']);
        $this->model = $this->model->where('city_id', '=', $filters['city_id'])
            ->notExpired()
            ->notDisabled();

        $params = [
            'condition' => [
                ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
            ],
            'order_by' => [
                're_properties.created_at' => 'DESC',
            ],
            'take' => $limit,
            'paginate' => [
                'per_page' => 12,
                'current_paged' => 1,
            ],
            'select' => [
                're_properties.*',
            ],
            'with' => [],
        ];

        return $this->advancedGet($params);
    }

    /**
     * {@inheritdoc}
     */
    public function getProperties($filters = [], $params = [])
    {
        $filters = array_merge([
            'keyword' => null,
            'type' => null,
            'bedroom' => null,
            'bathroom' => null,
            'floor' => null,
            'min_square' => null,
            'max_square' => null,
            'min_price' => null,
            'max_price' => null,
            'project' => null,
            'category_id' => null,
            'city_id' => null,
            'city' => null,
            'location' => null,
            'sort_by' => null,
            'latitude' => null,
            'longitude' => null,
            'latLngs-1' => null,
            'latLngs-2' => null,
            'latLngs-3' => null,
            'latLngs-4' => null,
        ], $filters);

        switch ($filters['sort_by']) {
            case 'date_asc':
                $orderBy = [
                    're_properties.created_at' => 'asc',
                ];
                break;
            case 'date_desc':
                $orderBy = [
                    're_properties.created_at' => 'desc',
                ];
                break;
            case 'price_asc':
                $orderBy = [
                    're_properties.price' => 'asc',
                ];
                break;
            case 'price_desc':
                $orderBy = [
                    're_properties.price' => 'desc',
                ];
                break;
            case 'name_asc':
                $orderBy = [
                    're_properties.name' => 'asc',
                ];
                break;
            case 'name_desc':
                $orderBy = [
                    're_properties.name' => 'desc',
                ];
                break;
            default:
                $orderBy = [
                    're_properties.created_at' => 'DESC',
                ];
                break;
        }

        $params = array_merge([
            'condition' => [
                ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
            ],
            'order_by' => [
                're_properties.created_at' => 'DESC',
            ],
            'take' => null,
            'paginate' => [
                'per_page' => 10,
                'current_paged' => 1,
            ],
            'select' => [
                're_properties.*',
            ],
            'with' => ['currency', 'city.state', 'category'],
        ], $params);

        $params['order_by'] = $orderBy;

        $this->model = $this->originalModel;

        $this->model = $this->model->notExpired()->notDisabled();

        if ($filters['keyword'] !== null) {
            //$areaData = explode(',',$filters['keyword']);
            $areaData = $filters['keyword'];
            //print_r($areaData);exit;
            if (count($areaData) >= 1) {

                $areaData = implode(',', $areaData);

                $cityAreasChild = 'WITH RECURSIVE tree AS (
                                               SELECT id,
                                                      city_area_name,
                                                      parent_id,
                                                      1 as level
                                               FROM city_area
                                               WHERE id in ( ' . $areaData . ')

                                               UNION ALL

                                               SELECT p.id,
                                                      p.city_area_name,
                                                      p.parent_id,
                                                      t.level + 1
                                               FROM city_area p
                                                 JOIN tree t ON t.id = p.parent_id
                                            )
                                            SELECT DISTINCT id
                                            FROM tree';
                $cityAreasChild = DB::select($cityAreasChild);

                $cityAreasChild = implode(',', array_column($cityAreasChild, 'id'));
                $cityAreasChild = explode(',', $cityAreasChild);

                $this->model = $this->model
                    ->whereIn('re_properties.city_area_id', $cityAreasChild);

                /*foreach ($areaData as $key=>$val)
                {
                    //  $this->model= $this->model->where('cities.name', 'LIKE', '%' . trim($areaData[0]) . '%');
                    if($key==0)
                    {
                        $this->model = $this->model
                            ->where(function (Builder $query) use ($val) {
                                return $query
                                    ->where('re_properties.name', 'LIKE', '%' . trim($val) . '%')
                                    ->orWhere('re_properties.location', 'LIKE', '%' . trim($val) . '%');
                            });
                    }
                    else
                    {
                        $this->model = $this->model
                            ->orwhere(function (Builder $query) use ($val) {
                                return $query
                                    ->where('re_properties.name', 'LIKE', '%' . trim($val) . '%')
                                    ->orWhere('re_properties.location', 'LIKE', '%' . trim($val) . '%');
                            });
                    }
                }*/
            } /*else {
         $this->model = $this->model
             ->where(function (Builder $query) use ($filters) {
                 return $query
                     ->where('re_properties.name', 'LIKE', '%' . $filters['keyword'] . '%')
                     ->orWhere('re_properties.location', 'LIKE', '%' . $filters['keyword'] . '%');
             });
     }*/


        }

        if ($filters['type'] !== null) {
            if ($filters['type'] == PropertyTypeEnum::SALE) {
                $this->model = $this->model->where('re_properties.type', $filters['type'])
                    ->where('re_properties.status', PropertyStatusEnum::SELLING);
            } else {
                $this->model = $this->model->where('re_properties.type', $filters['type'])
                    ->where('re_properties.status', PropertyStatusEnum::RENTING);
            }
        }

        if ($filters['bedroom']) {
            if ($filters['bedroom'] < 5) {
                $this->model = $this->model->where('re_properties.number_bedroom', $filters['bedroom']);
            } else {
                $this->model = $this->model->where('re_properties.number_bedroom', '>=', $filters['bedroom']);
            }
        }

        if ($filters['bathroom']) {
            if ($filters['bathroom'] < 5) {
                $this->model = $this->model->where('re_properties.number_bathroom', $filters['bathroom']);
            } else {
                $this->model = $this->model->where('re_properties.number_bathroom', '>=', $filters['bathroom']);
            }
        }

        if ($filters['floor']) {
            if ($filters['floor'] < 5) {
                $this->model = $this->model->where('re_properties.number_floor', $filters['floor']);
            } else {
                $this->model = $this->model->where('re_properties.number_floor', '>=', $filters['floor']);
            }
        }

        if ($filters['min_square'] !== null || $filters['max_square'] !== null) {
            $this->model = $this->model
                ->where(function ($query) use ($filters) {
                    $minSquare = Arr::get($filters, 'min_square');
                    $maxSquare = Arr::get($filters, 'max_square');

                    /**
                     * @var \Illuminate\Database\Query\Builder $query
                     */
                    if ($minSquare !== null) {
                        $query = $query->where('re_properties.square', '>=', $minSquare);
                    }

                    if ($maxSquare !== null) {
                        $query = $query->where('re_properties.square', '<=', $maxSquare);
                    }

                    return $query;
                });
        }

        if ($filters['min_price'] !== null || $filters['max_price'] !== null) {
            $this->model = $this->model
                ->where(function ($query) use ($filters) {

                    $minPrice = Arr::get($filters, 'min_price');
                    $maxPrice = Arr::get($filters, 'max_price');

                    return $this->applyPriceRange($query, $minPrice, $maxPrice);
                });
        }
        if ($filters['latitude'] !== null || $filters['longitude'] !== null) {
            $this->model = $this->model
                ->where(function ($query) use ($filters) {

                    $latitude = Arr::get($filters, 'latitude');
                    $longitude = Arr::get($filters, 'longitude');

                    /**
                     * @var Builder $query
                     */
                    if ($latitude !== null) {
                        $query = $query->where('re_properties.latitude', '=', $latitude);
                    }

                    if ($longitude !== null) {
                        $query = $query->where('re_properties.longitude', '=', $longitude);
                    }
                    return $query;
                });
        }
        if ($filters['latLngs-1'] !== null && $filters['latLngs-2'] !== null && $filters['latLngs-3'] !== null && $filters['latLngs-4'] !== null) {
            $this->model = $this->model
                ->where(function ($query) use ($filters) {

                    $latLngs1 = Arr::get($filters, 'latLngs-1');
                    $latLngs2 = Arr::get($filters, 'latLngs-2');
                    $latLngs3 = Arr::get($filters, 'latLngs-3');
                    $latLngs4 = Arr::get($filters, 'latLngs-4');
                    $latLngs1 = explode(',', $latLngs1);
                    $latLngs2 = explode(',', $latLngs2);
                    $latLngs3 = explode(',', $latLngs3);
                    $latLngs4 = explode(',', $latLngs4);
                    /**
                     * @var Builder $query
                     */
                    if ($latLngs1 !== null && $latLngs2 != null && $latLngs3 != null && $latLngs4 != null) {
                        $latitude[0] = $latLngs1[0];
                        $latitude[1] = $latLngs2[0];
                        $longitude[0] = $latLngs1[1];
                        $longitude[1] = $latLngs4[1];
                        $query = $query->whereBetween('re_properties.latitude', $latitude);
                        $query = $query->whereBetween('re_properties.longitude', $longitude);
                        /*$bindings = $query->getBindings();
                        $sql = str_replace('?', '%s', $query->toSql());
                        $sql = sprintf($sql, ...$bindings);
                        dd($sql);
                        echo $query->toSql();exit;*/
                    }
                    return $query;
                });
        }

        if ($filters['city'] !== null) {
            $this->model = $this->model
                ->join('cities', 'cities.id', '=', 're_properties.city_id')
                ->where('cities.slug', $filters['city']);
        }

        if ($filters['project'] !== null) {
            $this->model = $this->model->where('re_properties.project_id', $filters['project']);
        }

        if ($filters['category_id'] !== null) {
            $parent_category = app(\Botble\RealEstate\Repositories\Interfaces\CategoryInterface::class)->select(['re_categories.id'])->where('parent_id', $filters['category_id'])->get()->toArray();
            $sub_id = array_column($parent_category, 'id');
            if (!empty($parent_category)) {
                $sub_id[] = $filters['category_id'];
                $this->model = $this->model->whereIn('re_properties.category_id', $sub_id);
            } else {
                $this->model = $this->model->where('re_properties.category_id', $filters['category_id']);
            }
        }

        if ($filters['city_id']) {
            $this->model = $this->model->where('re_properties.city_id', $filters['city_id']);
        } elseif ($filters['location']) {
            $locationData = explode(',', $filters['location']);
            if (count($locationData) > 1) {
                $this->model = $this->model
                    ->join('cities', 'cities.id', '=', 're_properties.city_id')
                    ->where('cities.name', 'LIKE', '%' . trim($locationData[0]) . '%');
            } else {
                $this->model = $this->model
                    ->join('cities', 'cities.id', '=', 're_properties.city_id')
                    ->where('cities.name', 'LIKE', '%' . $filters['location'] . '%');
            }
        }
        return $this->advancedGet($params);
    }

    /**
     * {@inheritDoc}
     */
    public function getProperty(int $propertyId, array $with = [])
    {
        $params = [
            'condition' => [
                're_properties.id' => $propertyId,
                're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
            ],
            'with' => $with,
            'take' => 1,
        ];

        $this->model = $this->originalModel;

        $this->model = $this->model->notExpired()->notDisabled();

        return $this->advancedGet($params);
    }

    /**
     * {@inheritDoc}
     */
    public function getPropertiesByConditions(array $condition, $limit, array $with = [])
    {
        $this->model = $this->originalModel;

        $this->model = $this->model->notExpired()->notDisabled();

        $params = [
            'condition' => $condition,
            'with' => array_unique(array_merge($with, ['currency', 'city.state', 'category'])),
            'take' => $limit,
            'order_by' => ['re_properties.created_at' => 'DESC'],
        ];

        return $this->advancedGet($params);
    }
    public function getPropertiesByMap($filters = [], $params = [])
    {
        $filters = array_merge([
            'keyword' => null,
            'type' => null,
            'bedroom' => null,
            'bathroom' => null,
            'floor' => null,
            'min_square' => null,
            'max_square' => null,
            'unit' => null,
            'min_price' => null,
            'max_price' => null,
            'project' => null,
            'category_id' => null,
            'city_id' => null,
            'country_id' => null,
            'city' => null,
            'location' => null,
            'sort_by' => null,
            'latitude' => null,
            'longitude' => null,
            'points' => null,
            'f' => null,
            'boundary' => null,
            'bounds' => null,
        ], $filters);

        // A boundary drawn on the /properties map is the location filter:
        // it replaces any city/area/typed location in the same search.
        $boundary = $this->parseBoundary($filters['boundary']);
        if ($boundary) {
            $filters['keyword'] = null;
            $filters['city_id'] = null;
            $filters['city'] = null;
            $filters['location'] = null;
            $filters['country_id'] = null;
        }

        switch ($filters['sort_by']) {
            case 'date_asc':
                $orderBy = [
                    're_properties.created_at' => 'asc',
                ];
                break;
            case 'date_desc':
                $orderBy = [
                    're_properties.created_at' => 'desc',
                ];
                break;
            case 'price_asc':
            case 'price_desc':
                // Compared in USD: listings are stored in their own currency.
                $priceDirection = $filters['sort_by'] === 'price_asc' ? 'asc' : 'desc';
                $orderBy = [];
                break;
            case 'name_asc':
                $orderBy = [
                    're_properties.name' => 'asc',
                ];
                break;
            case 'name_desc':
                $orderBy = [
                    're_properties.name' => 'desc',
                ];
                break;
            default:
                $orderBy = [
                    're_properties.created_at' => 'DESC',
                ];
                break;
        }

        // Tie-breaker so rows sharing the sort value keep one fixed order -
        // the /properties list pages and its map-pin request must agree on
        // which property sits on which page.
        $orderBy['re_properties.id'] = 'desc';

        $params = array_merge([
            'condition' => [
                ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
            ],
            'order_by' => [
                're_properties.created_at' => 'DESC',
            ],
            'take' => null,
            'paginate' => [
                'per_page' => 10,
                'current_paged' => 1,
            ],
            'select' => [
                're_properties.*',
            ],
            'with' => ['currency', 'city.state', 'category'],
        ], $params);

        $params['order_by'] = $orderBy;

        $this->model = $this->originalModel;

        $this->model = $this->model->notExpired()->notDisabled();

        if (isset($priceDirection)) {
            $defaultRate = get_current_exchange_rate(cms_currency()->getDefaultCurrency());
            $this->model = $this->model->orderByRaw(
                're_properties.price / COALESCE((SELECT NULLIF(c.exchange_rate, 0) FROM re_currencies c WHERE c.id = re_properties.currency_id), ?) ' . $priceDirection,
                [$defaultRate]
            );
        }

        if ($filters['keyword'] !== null) {

            $areaData = $filters['keyword'];

            if (count($areaData) >= 1) {

                $areaData = implode(',', $areaData);

                $cityAreasChild = 'WITH RECURSIVE tree AS (
                                               SELECT id,
                                                      city_area_name,
                                                      parent_id,
                                                      1 as level
                                               FROM city_area
                                               WHERE id in ( ' . $areaData . ')

                                               UNION ALL

                                               SELECT p.id,
                                                      p.city_area_name,
                                                      p.parent_id,
                                                      t.level + 1
                                               FROM city_area p
                                                 JOIN tree t ON t.id = p.parent_id
                                            )
                                            SELECT DISTINCT id
                                            FROM tree';
                $cityAreasChild = DB::select($cityAreasChild);

                $cityAreasChild = implode(',', array_column($cityAreasChild, 'id'));
                $cityAreasChild = explode(',', $cityAreasChild);

                $this->model = $this->model
                    ->whereIn('re_properties.city_area_id', $cityAreasChild);
            }
        }

        if ($filters['type'] === 'sold') {
            // "Sold" in the search bar's Transaction Type: sale listings
            // that have been sold.
            $this->model = $this->model->where('re_properties.type', PropertyTypeEnum::SALE)
                ->where('re_properties.status', PropertyStatusEnum::SOLD);
        } elseif ($filters['type'] !== null) {
            if ($filters['type'] == PropertyTypeEnum::SALE) {
                $this->model = $this->model->where('re_properties.type', $filters['type'])
                    ->where('re_properties.status', PropertyStatusEnum::SELLING);
            } else {
                $this->model = $this->model->where('re_properties.type', $filters['type'])
                    ->where('re_properties.status', PropertyStatusEnum::RENTING);
            }
        }

        if ($filters['bedroom']) {
            if ($filters['bedroom'] < 5) {
                $this->model = $this->model->where('re_properties.number_bedroom', $filters['bedroom']);
            } else {
                $this->model = $this->model->where('re_properties.number_bedroom', '>=', $filters['bedroom']);
            }
        }

        if ($filters['bathroom']) {
            if ($filters['bathroom'] < 5) {
                $this->model = $this->model->where('re_properties.number_bathroom', $filters['bathroom']);
            } else {
                $this->model = $this->model->where('re_properties.number_bathroom', '>=', $filters['bathroom']);
            }
        }

        if ($filters['floor']) {
            if ($filters['floor'] < 5) {
                $this->model = $this->model->where('re_properties.number_floor', $filters['floor']);
            } else {
                $this->model = $this->model->where('re_properties.number_floor', '>=', $filters['floor']);
            }
        }

        //changing min and max square values according to square feet
        if ($filters['min_square'] !== null || $filters['max_square'] !== null || $filters['unit'] !== null) {
            switch ($filters['unit']) {
                case 'ft²':
                    $filters['min_square'] = $filters['min_square'];
                    $filters['max_square'] = $filters['max_square'];
                    break;
                case 'm²':
                    $filters['min_square'] = $filters['min_square'] * 10.764;
                    $filters['max_square'] = $filters['max_square'] * 10.764;
                    break;
                case 'marla':
                    $filters['min_square'] = $filters['min_square'] * 225;
                    $filters['max_square'] = $filters['max_square'] * 225;
                    break;
                case 'yard':
                    $filters['min_square'] = $filters['min_square'] * 9;
                    $filters['max_square'] = $filters['max_square'] * 9;
                    break;
                case 'kanal':
                    $filters['min_square'] = $filters['min_square'] * 4500;
                    $filters['max_square'] = $filters['max_square'] * 4500;
                    break;
            }

            $this->model = $this->model
                ->where(function ($query) use ($filters) {
                    //                    $minSquare = Arr::get($filters, 'min_square');
//                    $maxSquare = Arr::get($filters, 'max_square');
                    /**
                     * @var \Illuminate\Database\Query\Builder $query
                     */
                    if ($filters['min_square'] > 0) {
                        $query = $query->where('re_properties.square', '>=', (int) $filters['min_square']);
                    }

                    if ($filters['max_square'] > 0) {

                        $query = $query->where('re_properties.square', '<=', (int) $filters['max_square']);
                        //                        dd($query->get());
                    }


                    return $query;
                });
        }

        if ($filters['min_price'] !== null || $filters['max_price'] !== null) {
            $this->model = $this->model
                ->where(function ($query) use ($filters) {

                    $minPrice = Arr::get($filters, 'min_price');
                    $maxPrice = Arr::get($filters, 'max_price');

                    return $this->applyPriceRange($query, $minPrice, $maxPrice);
                });
        }
        if ($filters['latitude'] !== null || $filters['longitude'] !== null) {
            $this->model = $this->model
                ->where(function ($query) use ($filters) {

                    $latitude = Arr::get($filters, 'latitude');
                    $longitude = Arr::get($filters, 'longitude');

                    /**
                     * @var Builder $query
                     */
                    if ($latitude !== null) {
                        $query = $query->where('re_properties.latitude', '=', $latitude);
                    }

                    if ($longitude !== null) {
                        $query = $query->where('re_properties.longitude', '=', $longitude);
                    }
                    return $query;
                });
        }
        if ($boundary) {
            // Bounding box first (indexed, cheap), then the exact
            // point-in-polygon test. The WKT is a binding, never inlined.
            $lats = array_column($boundary, 0);
            $lngs = array_column($boundary, 1);
            $wkt = 'POLYGON((' . implode(',', array_map(function ($point) {
                return $point[1] . ' ' . $point[0];
            }, $boundary)) . '))';

            $this->model = $this->model
                ->whereNotNull('re_properties.latitude')
                ->whereNotNull('re_properties.longitude')
                ->whereBetween('re_properties.latitude', [min($lats), max($lats)])
                ->whereBetween('re_properties.longitude', [min($lngs), max($lngs)])
                ->whereRaw('ST_Contains(ST_GeomFromText(?), POINT(re_properties.longitude, re_properties.latitude))', [$wkt]);
        }

        // The visible /properties map area ("south,west,north,east"): the
        // side list shows only what's on screen. Narrows the search - unlike
        // a boundary it keeps any city/area/keyword.
        $bounds = $this->parseBounds($filters['bounds']);
        if ($bounds) {
            [$south, $west, $north, $east] = $bounds;

            $this->model = $this->model
                ->whereNotNull('re_properties.latitude')
                ->whereNotNull('re_properties.longitude')
                ->whereBetween('re_properties.latitude', [$south, $north]);

            if ($west <= $east) {
                $this->model = $this->model->whereBetween('re_properties.longitude', [$west, $east]);
            } else {
                // The view crosses the antimeridian.
                $this->model = $this->model->where(function ($query) use ($west, $east) {
                    $query->where('re_properties.longitude', '>=', $west)
                        ->orWhere('re_properties.longitude', '<=', $east);
                });
            }
        }

        if ($filters['city'] !== null) {
            $this->model = $this->model
                ->join('cities', 'cities.id', '=', 're_properties.city_id')
                ->where('cities.slug', $filters['city']);
        }

        if ($filters['project'] !== null) {
            $this->model = $this->model->where('re_properties.project_id', $filters['project']);
        }

        if ($filters['category_id'] !== null) {
            $parent_category = app(\Botble\RealEstate\Repositories\Interfaces\CategoryInterface::class)->select(['re_categories.id'])->where('parent_id', $filters['category_id'])->get()->toArray();
            $sub_id = array_column($parent_category, 'id');
            if (!empty($parent_category)) {
                $sub_id[] = $filters['category_id'];
                $this->model = $this->model->whereIn('re_properties.category_id', $sub_id);
            } else {
                $this->model = $this->model->where('re_properties.category_id', $filters['category_id']);
            }
        }

        if (is_array($filters['f']) && $filters['f']) {
            $this->model = $this->applyAdvancedFilters($this->model, $filters['f'], $filters['category_id']);
        }

        if ($filters['city_id']) {
            $this->model = $this->model->where('re_properties.city_id', $filters['city_id']);
        } elseif ($filters['location']) {
            // Free-text location box ("City, Neighborhood, Address or MLS
            // Number"): match the city name, the city-area (neighbourhood)
            // name, the address, or the GEM listing number. Text after the
            // first comma (e.g. "Lahore, Punjab") is ignored, as before.
            // Subqueries rather than joins so rows never duplicate and
            // properties without a city can still match by address/number.
            $term = trim(explode(',', $filters['location'])[0]);
            $like = '%' . addcslashes($term, '%_\\') . '%';

            $this->model = $this->model->where(function ($query) use ($like, $term) {
                // gem_listing_number isn't populated yet, so a bare number
                // also matches the property id as a stand-in listing number.
                if (ctype_digit($term)) {
                    $query->orWhere('re_properties.id', (int) $term);
                }

                $query
                    ->orWhereIn('re_properties.city_id', function ($sub) use ($like) {
                        $sub->select('id')->from('cities')->where('name', 'LIKE', $like);
                    })
                    ->orWhereIn('re_properties.city_area_id', function ($sub) use ($like) {
                        $sub->select('id')->from('city_area')->where('city_area_name', 'LIKE', $like);
                    })
                    ->orWhere('re_properties.location', 'LIKE', $like)
                    ->orWhere('re_properties.gem_listing_number', 'LIKE', $like);
            });
        } elseif ($filters['country_id']) {
            // Coarser country-wide fallback used when there's no city-level
            // match for the visitor's resolved location (see
            // FlexHomeController::getMapSearchPropertiesWithLocationDefault()).
            $this->model = $this->model->where('re_properties.country_id', $filters['country_id']);
        }

        // The map's pins / clusters (getMapPinsOrClusters) build their own
        // queries on top of exactly the same matching.
        if (! empty($params['query_only'])) {
            $this->applyConditions($params['condition']);
            $query = $this->model;
            // Same order as the list pages, so a pin's place in this order
            // tells the map which list page its card is on.
            foreach ($params['order_by'] as $column => $direction) {
                $query = $query->orderBy($column, $direction);
            }
            $this->resetModel();

            return $query;
        }

        return $this->advancedGet($params);
    }

    /**
     * The /properties map's markers for the visible area: every matching
     * listing as a pin when there are few enough (or the map is zoomed right
     * in), otherwise server-side grid clusters of about 60 screen pixels with
     * their real counts. Without `bounds` the response also carries the
     * search's total and extent, so a new search can fit the map to it.
     */
    public function getMapPinsOrClusters($filters = [], int $zoom = 6, int $pinLimit = 2000): array
    {
        $hasBounds = ! empty($filters['bounds']);
        $zoom = max(1, min(20, $zoom));

        $base = $this->getPropertiesByMap($filters, ['query_only' => true])
            ->toBase()
            ->whereNotNull('re_properties.latitude')
            ->whereNotNull('re_properties.longitude');
        $base->columns = null;

        // Counting / grouping doesn't need the list order (its price-sort
        // expression carries bindings of its own).
        $unordered = clone $base;
        $unordered->orders = null;
        $unordered->bindings['order'] = [];

        // One grouped query gives the per-cell counts; their sum is the
        // number in view and their min/max the extent - no separate count.
        // Grid cell in degrees for ~60px at this zoom (256px tiles).
        $cell = 360 / (2 ** $zoom) * 60 / 256;

        $clusters = (clone $unordered)
            ->selectRaw(
                'COUNT(*) AS n, AVG(re_properties.latitude) AS lat, AVG(re_properties.longitude) AS lng,'
                . ' MIN(re_properties.latitude) AS south, MIN(re_properties.longitude) AS west,'
                . ' MAX(re_properties.latitude) AS north, MAX(re_properties.longitude) AS east'
            )
            ->groupByRaw('FLOOR(re_properties.latitude / ?), FLOOR(re_properties.longitude / ?)', [$cell, $cell])
            ->get();

        $inView = (int) $clusters->sum('n');
        $result = ['in_view' => $inView];

        if (! $hasBounds) {
            $result['total'] = $inView;
            $result['extent'] = $inView ? [
                'south' => (float) $clusters->min('south'),
                'west' => (float) $clusters->min('west'),
                'north' => (float) $clusters->max('north'),
                'east' => (float) $clusters->max('east'),
            ] : null;
        }

        if ($inView <= $pinLimit || $zoom >= 15) {
            $result['mode'] = 'pins';
            $result['pins'] = (clone $base)
                ->select(['re_properties.id', 're_properties.latitude', 're_properties.longitude'])
                ->limit($pinLimit)
                ->get()
                ->map(fn ($row) => ['id' => (int) $row->id, 'latitude' => (float) $row->latitude, 'longitude' => (float) $row->longitude])
                ->all();

            return $result;
        }

        $result['mode'] = 'clusters';
        $result['clusters'] = $clusters->map(fn ($row) => [
            'count' => (int) $row->n,
            'latitude' => round((float) $row->lat, 6),
            'longitude' => round((float) $row->lng, 6),
            'bounds' => [round((float) $row->south, 6), round((float) $row->west, 6), round((float) $row->north, 6), round((float) $row->east, 6)],
        ])->values()->all();

        return $result;
    }

    public function delete(Model $model)
    {
        $model->is_deleted = 1;
        $model->save();
    }

    /**
     * Min/max price filter. The visitor types amounts in the currency they
     * are browsing in, while listings can be priced in any currency (NULL =
     * admin default), so both sides are compared in USD
     * (rates are units per 1 USD). The 1e-9 slack keeps an exact boundary
     * amount from falling out to floating-point rounding.
     *
     * @param Builder|\Illuminate\Database\Query\Builder $query
     * @param mixed $minPrice
     * @param mixed $maxPrice
     * @return Builder|\Illuminate\Database\Query\Builder
     */
    /**
     * /properties advanced filters (`f[...]`), whitelisted by SearchFilters:
     * the common filters always, plus the picked subcategory's own filters
     * when exactly one subcategory is selected. Anything else is ignored.
     */
    protected function applyAdvancedFilters($query, array $input, $categoryId)
    {
        $codes = $this->searchCategoryCodes($categoryId);
        // SCRUM-129 - area ranges are typed in the unit picked in the top bar
        // (the Filters modal labels them with it); any f[area_unit] is ignored.
        $areaUnit = area_unit_ascii();

        // --- Common filters -------------------------------------------------
        $common = SearchFilters::commonFor($codes);

        $days = (string) ($input['listed_since'] ?? '');
        if (isset($common['listed_since']) && array_key_exists($days, SearchFilters::LISTED_SINCE)) {
            $query = $query->where('re_properties.date_published', '>=', now()->subDays((int) $days));
        }

        $status = (string) ($input['construction_status'] ?? '');
        if (isset($common['construction_status']) && array_key_exists($status, SearchFilters::optionsOf('construction_status'))) {
            $query = $query->whereRaw($this->detailText('construction_status') . ' = ?', [$status]);
        }

        $keywords = trim(mb_substr((string) ($input['keywords'] ?? ''), 0, 100));
        if (isset($common['keywords']) && $keywords !== '') {
            $like = '%' . addcslashes($keywords, '%_\\') . '%';
            $query = $query->where(function ($q) use ($like) {
                $q->where('re_properties.name', 'LIKE', $like)
                    ->orWhere('re_properties.description', 'LIKE', $like)
                    ->orWhere('re_properties.location', 'LIKE', $like);
            });
        }

        // --- Subcategory filters (one subcategory picked) -------------------
        if (count($codes) !== 1) {
            return $query;
        }

        foreach (SearchFilters::forCode($codes[0]) as $key => $spec) {
            $keys = explode('|', $key);
            $type = SearchFilters::typeOf($key);

            switch ($spec[0]) {
                case 'range':
                case 'min':
                    foreach (['min' => '>=', 'max' => '<='] as $bound => $operator) {
                        if ($bound === 'max' && $spec[0] === 'min') {
                            continue;
                        }

                        $raw = $input[$key . '_' . $bound] ?? null;
                        if (! is_numeric($raw) || $raw < 0) {
                            continue;
                        }

                        $query = $this->whereNumeric($query, $keys[0], $type, $operator, (float) $raw, $areaUnit);
                    }

                    break;

                case 'select':
                    $value = (string) ($input[$key] ?? '');
                    if (array_key_exists($value, SearchFilters::optionsOf($key))) {
                        $query = $query->whereRaw($this->detailText($keys[0]) . ' = ?', [$value]);
                    }

                    break;

                case 'bool':
                    if (filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        $query = $query->where(function ($q) use ($keys) {
                            foreach ($keys as $part) {
                                $q->orWhereRaw($this->detailText($part) . " = 'true'");
                            }
                        });
                    }

                    break;

                case 'rooms':
                    // SCRUM-128 - like the old search-bar Beds / Baths: 1-4 exactly, 5 = "5+".
                    $count = (int) ($input[$key] ?? 0);
                    if ($count >= 1 && $count <= 5) {
                        $query = $query->where(SearchFilters::COLUMNS[$keys[0]]['column'], $count === 5 ? '>=' : '=', $count);
                    }

                    break;

                case 'text':
                    $text = trim(mb_substr((string) ($input[$key] ?? ''), 0, 100));
                    if ($text !== '') {
                        $like = '%' . addcslashes($text, '%_\\') . '%';
                        $query = $query->where(function ($q) use ($keys, $like) {
                            foreach ($keys as $part) {
                                // JSON values compare as binary (case-sensitive): "ground" must find "Ground".
                                $q->orWhereRaw('LOWER(' . $this->detailText($part) . ') LIKE ?', [mb_strtolower($like)]);
                            }
                        });
                    }

                    break;
            }
        }

        return $query;
    }

    /** Category codes a category_id covers: itself, or a group's subcategories. */
    protected function searchCategoryCodes($categoryId): array
    {
        if (! $categoryId) {
            return [];
        }

        $codes = DB::table('re_categories')
            ->where('id', (int) $categoryId)
            ->orWhere('parent_id', (int) $categoryId)
            ->whereNotNull('code')
            ->pluck('code')
            ->all();

        return array_values(array_intersect(TypeSchemas::codes(), $codes));
    }

    /** SQL for a `details` value as text (keys come from SearchFilters, never the request). */
    protected function detailText(string $key): string
    {
        return "JSON_UNQUOTE(JSON_EXTRACT(re_properties.details, '$.\"" . preg_replace('/[^a-z0-9_]/', '', $key) . "\"'))";
    }

    protected function whereNumeric($query, string $key, ?string $type, string $operator, float $value, string $areaUnit)
    {
        if ($type === 'area') {
            $value = (float) getSqFeet($value, $areaUnit);
        }

        $expression = isset(SearchFilters::COLUMNS[$key])
            ? SearchFilters::COLUMNS[$key]['column']
            : 'CAST(' . $this->detailText($key) . ' AS DECIMAL(18,2))';

        if ($type === 'money') {
            // Stored in the listing's own currency; compare in USD like
            // applyPriceRange() so the visitor's currency is respected.
            $visitorRate = get_current_exchange_rate();
            $defaultRate = get_current_exchange_rate(cms_currency()->getDefaultCurrency());
            $expression = '(' . $expression . ' / COALESCE((SELECT NULLIF(c.exchange_rate, 0) FROM re_currencies c WHERE c.id = re_properties.currency_id), ?))';

            return $query->whereRaw($expression . ' ' . $operator . ' ?', [$defaultRate, $value / $visitorRate]);
        }

        return $query->whereRaw($expression . ' ' . $operator . ' ?', [$value]);
    }

    protected function applyPriceRange($query, $minPrice, $maxPrice)
    {
        $visitorRate = get_current_exchange_rate();
        $defaultRate = get_current_exchange_rate(cms_currency()->getDefaultCurrency());

        $priceInUsd = 're_properties.price / COALESCE((SELECT NULLIF(c.exchange_rate, 0) FROM re_currencies c WHERE c.id = re_properties.currency_id), ?)';

        if (is_numeric($minPrice)) {
            $query->whereRaw($priceInUsd . ' >= ?', [$defaultRate, $minPrice / $visitorRate * (1 - 1e-9)]);
        }

        if (is_numeric($maxPrice)) {
            $query->whereRaw($priceInUsd . ' <= ?', [$defaultRate, $maxPrice / $visitorRate * (1 + 1e-9)]);
        }

        return $query;
    }

    /**
     * Parse the visible map area ("south,west,north,east"). Anything
     * malformed returns null, so the filter is simply skipped.
     *
     * @param mixed $value
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected function parseBounds($value): ?array
    {
        if (!is_string($value) || $value === '' || strlen($value) > 100) {
            return null;
        }

        $parts = explode(',', $value);
        if (count($parts) !== 4) {
            return null;
        }

        foreach ($parts as $part) {
            if (!is_numeric($part)) {
                return null;
            }
        }

        [$south, $west, $north, $east] = array_map(function ($part) {
            return round((float) $part, 6);
        }, $parts);

        if ($south < -90 || $north > 90 || $south > $north
            || $west < -180 || $west > 180 || $east < -180 || $east > 180) {
            return null;
        }

        return [$south, $west, $north, $east];
    }

    /**
     * Parse a map-drawn boundary ("lat,lng|lat,lng|...") into a closed ring
     * of [lat, lng] pairs. Anything malformed returns null, so the filter is
     * simply skipped rather than erroring.
     *
     * @param mixed $value
     * @return array<int, array{0: float, 1: float}>|null
     */
    protected function parseBoundary($value): ?array
    {
        if (!is_string($value) || $value === '' || strlen($value) > 5000) {
            return null;
        }

        $points = [];
        foreach (explode('|', $value) as $pair) {
            $parts = explode(',', $pair);
            if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
                return null;
            }

            $lat = round((float) $parts[0], 6);
            $lng = round((float) $parts[1], 6);
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                return null;
            }

            $points[] = [$lat, $lng];
        }

        if ($points && $points[0] === end($points)) {
            array_pop($points);
        }

        if (count($points) < 3 || count($points) > 100) {
            return null;
        }

        $points[] = $points[0];

        return $points;
    }
}
