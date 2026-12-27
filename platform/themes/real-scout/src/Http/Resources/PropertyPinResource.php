<?php

namespace Theme\FlexHome\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * /properties map pins.
 *
 * In the "all pins" list (rows selected with only id/latitude/longitude)
 * it returns just those three fields, keeping a 1000+ pin response small.
 * For a single clicked pin (type=map-pin, full row with relations) it adds
 * what the popup shows.
 */
class PropertyPinResource extends PropertyResource
{
    /**
     * @param Request $request
     * @return array
     */
    public function toArray($request)
    {
        if (! array_key_exists('name', $this->resource->getAttributes())) {
            return [
                'id' => $this->id,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ];
        }

        return Arr::only(parent::toArray($request), [
            'id',
            'name',
            'name_short',
            'url',
            'image',
            'price',
            'price_alternatives',
            'location',
            'address',
            'number_bedroom',
            'number_bathroom',
            'square',
            'square_text',
            'latitude',
            'longitude',
        ]);
    }
}
