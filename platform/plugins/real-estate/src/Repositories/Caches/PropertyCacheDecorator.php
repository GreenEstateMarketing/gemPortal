<?php

namespace Botble\RealEstate\Repositories\Caches;

use Botble\RealEstate\Repositories\Interfaces\PropertyInterface;
use Botble\Support\Repositories\Caches\CacheAbstractDecorator;

class PropertyCacheDecorator extends CacheAbstractDecorator implements PropertyInterface
{
    /**
     * {@inheritdoc}
     */
    public function getRelatedProperties($filters = [], $limit = 4)
    {
        return $this->getDataIfExistCache(__FUNCTION__, func_get_args());
    }

    /**
     * {@inheritdoc}
     */
    public function getProperties($filters = [], $params = [])
    {
        return $this->getDataIfExistCache(__FUNCTION__, func_get_args());
    }

    /**
     * {@inheritdoc}
     */
    public function getProperty(int $propertyId, array $with = [])
    {
        return $this->getDataIfExistCache(__FUNCTION__, func_get_args());
    }

    /**
     * {@inheritDoc}
     */
    public function getPropertiesByConditions(array $condition, $limit, array $with = [])
    {
        return $this->getDataIfExistCache(__FUNCTION__, func_get_args());
    }

    public function getPropertiesByMap($filters = [], $params = [])
    {
        return $this->getDataIfExistCache(__FUNCTION__, [$filters, $params, $this->visitorUnits()]);
    }

    public function getMapPinsOrClusters($filters = [], int $zoom = 6, int $pinLimit = 2000): array
    {
        return $this->getDataIfExistCache(__FUNCTION__, [$filters, $zoom, $pinLimit, $this->visitorUnits()]);
    }

    /**
     * SCRUM-129 - /properties searches read the visitor's own area unit (area
     * ranges) and currency (price ranges) from their cookies, so a cached
     * result must not be shared between visitors with different ones. Passed
     * as an extra trailing argument: it only goes into the cache key - PHP
     * ignores it when the repository method is called.
     */
    protected function visitorUnits(): array
    {
        return [
            'area_unit' => area_unit_ascii(),
            'currency' => optional(get_application_currency())->title,
        ];
    }
}
