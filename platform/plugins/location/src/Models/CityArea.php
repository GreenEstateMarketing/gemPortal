<?php

namespace Botble\Location\Models;

use Botble\Base\Traits\EnumCastable;
use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use AngelSourceLabs\LaravelSpatial\Eloquent\SpatialTrait;

class CityArea extends BaseModel
{
    use \App\Support\DbTranslation\TranslatesDbContent;

    /**
     * Machine-translated for Urdu visitors (see TranslatesDbContent).
     */
    protected array $dbTranslatable = ['city_area_name'];

    use EnumCastable;
    use SpatialTrait;


    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'city_area';

    /**
     * @var array
     */
    protected $fillable = [
        'id',
        'city_id',
        'parent_id',
        'city_area_name',
        'city_area_location',
    ];

    protected $spatialFields = [
        'city_area_location'
    ];

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function parent()
    {
        return $this->belongsTo(CityArea::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(CityArea::class, 'parent_id');
    }

}
