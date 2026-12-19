<?php

namespace Theme\FlexHome\Http\Resources;

use Botble\RealEstate\Enums\PropertyTypeEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use RvMedia;

class PropertyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request)
    {
        $price = format_price($this->price, $this->currency);
        $priceSuffix = '';

        if ($this->type == PropertyTypeEnum::RENT) {
            $priceSuffix = ' / ' . Str::lower($this->period->label());
            $price .= $priceSuffix;
        }

        $image = $this->image ? RvMedia::getImageUrl($this->image, 'small', false, RvMedia::getDefaultImage()) : null;

        $images = [];

        foreach ($this->images as $item) {
            $images[] = RvMedia::getImageUrl($item, 'small', false, RvMedia::getDefaultImage());
        }

        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'name_short'      => mb_substr((string) $this->name, 0, 40),
            'url'             => $this->url,
            'description'     => $this->description,
            'image'           => $image,
            'images'          => $this->images,
            'price'           => $price,
            // Same price in the admin's tooltip currencies (minus the
            // visitor's own) - drives the hover tooltip, see price-tooltip.js.
            'price_alternatives' => price_alternatives($this->price, $this->currency, $priceSuffix),
            // SCRUM-119 - a typed-in city that matched no known city still shows.
            'location'        => $this->city
                ? $this->city->name . ($this->city->state ? ', ' . $this->city->state->name : '')
                : (collect([($this->details ?: [])['loc_city'] ?? null, ($this->details ?: [])['loc_province'] ?? null])->filter()->implode(', ') ?: null),
            // Street address as entered on the listing (the "location" key
            // above is the city/state line).
            'address'         => $this->location,
            'number_bedroom'  => $this->number_bedroom,
            'number_bathroom' => $this->number_bathroom,
            'square'          => $this->square,
            'square_text'     => $this->square_text,
            'type'            => $this->type,
            'period'          => $this->period,
            'status'          => $this->status,
            'status_html'     => $this->status->toHtml(),
            'category_name'   => $this->category->name ?? null,
            'category_id'   => $this->category->id ?? null,
            'category_parent_id'   => $this->category->parent_id ?? null,
            'category_code' => $this->category->code ?? null,
            'latitude'   => $this->latitude,
            'longitude'   => $this->longitude
        ];
    }
}
