<?php

namespace Botble\RealEstate\Supports;

use Illuminate\Support\Facades\DB;

/**
 * Spatial SQL fragments that work on both MySQL 8 and MariaDB / MySQL 5.7.
 *
 * MySQL 8 reads WKT for geographic SRID 4326 as lat-first unless told
 * otherwise, so it needs ST_GeomFromText(wkt, 4326, 'axis-order=long-lat').
 * MariaDB and MySQL 5.7 have no axis-order option (the 3-argument call is a
 * hard "Incorrect parameter count" error, SQLSTATE 1582) and always read WKT
 * as x-first - which is the same long-lat order, so the 2-argument form is
 * the exact equivalent there.
 */
class SpatialSql
{
    protected static ?bool $supportsAxisOrder = null;

    /**
     * ST_GeomFromText() for SRID 4326 in long-lat order. $wktSql is an SQL
     * expression: a '?' placeholder or an already-quoted WKT literal.
     */
    public static function geomFromText(string $wktSql): string
    {
        return static::supportsAxisOrder()
            ? "ST_GeomFromText($wktSql, 4326, 'axis-order=long-lat')"
            : "ST_GeomFromText($wktSql, 4326)";
    }

    /**
     * Centroid of a geometry column. MySQL 8's ST_Centroid() refuses
     * geographic SRIDs, so the values are reinterpreted under the flat
     * SRID 0 first; MariaDB / 5.7 have no SRID-setter form of ST_SRID() and
     * compute the centroid of any SRID directly.
     */
    public static function centroid(string $column): string
    {
        return static::supportsAxisOrder()
            ? "ST_Centroid(ST_SRID($column, 0))"
            : "ST_Centroid($column)";
    }

    public static function supportsAxisOrder(): bool
    {
        if (static::$supportsAxisOrder !== null) {
            return static::$supportsAxisOrder;
        }

        $connection = DB::connection();

        if (method_exists($connection, 'isMaria') && $connection->isMaria()) {
            return static::$supportsAxisOrder = false;
        }

        $version = (string) $connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);

        return static::$supportsAxisOrder = version_compare($version, '8.0.0', '>=');
    }
}
