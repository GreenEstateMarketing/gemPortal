<?php

namespace Botble\RealEstate\Repositories\Interfaces;

use Botble\RealEstate\Models\Property;
use Botble\Support\Repositories\Interfaces\RepositoryInterface;

interface PropertyInterface extends RepositoryInterface
{
    /**
     * @param int $propertyId
     * @param int $limit
     * @return array
     */
    public function getRelatedProperties($filters = [], $limit = 4);

    /**
     * @param array $filters
     * @param array $params
     * @return array
     */
    public function getProperties($filters = [], $params = []);

    /**
     * @param int $propertyId
     * @param array $with
     * @return Property
     */
    public function getProperty(int $propertyId, array $with = []);

    /**
     * @param array $condition
     * @param int $limit
     * @param array $with
     * @return array
     */
    public function getPropertiesByConditions(array $condition, $limit, array $with = []);
    public function getPropertiesByMap($filters = [], $params = []);

    /** The /properties map's pins or clusters for the visible area (see the Eloquent repository). */
    public function getMapPinsOrClusters($filters = [], int $zoom = 6, int $pinLimit = 2000): array;
}
