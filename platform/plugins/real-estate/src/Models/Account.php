<?php

namespace Botble\RealEstate\Models;

use Botble\RealEstate\Supports\SpatialSql;
use Botble\RealEstate\Models\Concerns\DefersSignatureColumn;
use App\Models\Rating;
use Botble\Base\Supports\Avatar;
use Botble\Location\Models\City;
use Botble\Media\Models\MediaFile;
use Botble\RealEstate\Notifications\ResetPasswordNotification;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\HasApiTokens;
use Storage;

/**
 * @mixin \Eloquent
 */
class Account extends Authenticatable
{
    use \App\Support\DbTranslation\TranslatesDbContent;

    /**
     * Machine-translated for Urdu visitors (see TranslatesDbContent).
     */
    protected array $dbTranslatable = ['description'];

    use Notifiable;
    use HasApiTokens;
    use DefersSignatureColumn;

    /**
     * @var string
     */
    protected $table = 're_accounts';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'username',
        'email',
        'password',
        'avatar_id',
        'dob',
        'phone',
        'cnic',
        'description',
        'gender',
        'credits',
        'agent_area',
        'confirmed_at',
        'image_path',
        'image_position',
        'city_id',
        'city_area_id',
        'signature',
        'signature_source',
        'signature_created_at',
        'years_of_experience',
        'locale',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
        'signature',
    ];

    /**
     * @var array
     */
    protected $casts = [
        'dob' => 'datetime',
        'signature_created_at' => 'datetime',
        'package_start_date' => 'datetime',
        'package_end_date' => 'datetime',
    ];

    /**
     * Send the password reset notification.
     *
     * @param string $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function avatar()
    {
        return $this->belongsTo(MediaFile::class)->withDefault();
    }

    /**
     * @return \Illuminate\Contracts\Routing\UrlGenerator|string
     */
    public function getAvatarUrlAttribute()
    {
        return $this->avatar->url ? Storage::url($this->avatar->url) : (new Avatar)->create($this->getFullName())->toBase64();
    }

    /** CSS object-position values image_position may hold ("50% 30%"). */
    public const IMAGE_POSITION_PATTERN = '/^(100(\.0{1,2})?|\d{1,2}(\.\d{1,2})?)% (100(\.0{1,2})?|\d{1,2}(\.\d{1,2})?)%$/';

    /**
     * SCRUM-126 - the agent's photo for public pages: the uploaded photo
     * (image_path), else the generated / media-library avatar.
     */
    public function getPhotoUrlAttribute(): string
    {
        return $this->image_path ? Storage::url($this->image_path) : $this->avatar_url;
    }

    /**
     * SCRUM-126 - which part of the photo shows in a fixed frame (CSS
     * object-position), set by dragging it on the admin agent form.
     */
    public function getPhotoPositionAttribute(): string
    {
        $position = (string) $this->image_position;

        return $this->image_path && preg_match(self::IMAGE_POSITION_PATTERN, $position) ? $position : '50% 50%';
    }

    /**
     * @return bool
     */
    public function hasSignature()
    {
        return $this->signaturePresent();
    }

    /**
     * @return string|null
     */
    public function getSignatureDataUriAttribute()
    {
        if (! $this->hasSignature()) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($this->signature);
    }

    /**
     * Always capitalize the first name when we retrieve it
     * @param string $value
     * @return string
     */
    public function getFirstNameAttribute($value)
    {
        return ucfirst($value);
    }

    /**
     * Always capitalize the last name when we retrieve it
     * @param string $value
     * @return string
     */
    public function getLastNameAttribute($value)
    {
        return ucfirst($value);
    }

    /**
     * @return string
     */
    public function getFullName()
    {
        return ucfirst($this->first_name) . ' ' . ucfirst($this->last_name);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\MorphMany
     */
    public function properties()
    {
        return $this->morphMany(Property::class, 'author');
    }

    /**
     * @return BelongsToMany
     */
    public function spokenLanguages(): BelongsToMany
    {
        return $this->belongsToMany(SpokenLanguage::class, 're_account_spoken_languages', 'account_id', 'spoken_language_id');
    }

    /**
     * @return BelongsToMany
     */
    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 're_account_categories', 'account_id', 'category_id');
    }

    /**
     * @return BelongsTo
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class)->withDefault();
    }

    /**
     * @return HasMany
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class, 'agent_id');
    }

    /**
     * @return bool
     */
    public function canPost(): bool
    {
        return true;
    }

    /**
     * Agents whose drawn coverage area (agent_area, set via the agent map
     * tool) contains the given point. Stored/queried with an explicit
     * long-lat axis order to avoid MySQL 8's default lat-first
     * interpretation for SRID 4326 (see AccountController for the
     * matching write-side fix).
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param float $longitude
     * @param float $latitude
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeCoveringPoint($query, $longitude, $latitude)
    {
        return $query->whereNotNull('agent_area')->whereRaw(
            'ST_CONTAINS(agent_area, ' . SpatialSql::geomFromText('?') . ')',
            ['POINT(' . $longitude . ' ' . $latitude . ')']
        );
    }

    public function getConsults($property_id = '')
    {
        $cacheKey = 'account_unread_consults_' . $this->id . '_' . ($property_id !== '' ? $property_id : 'all');

        return Cache::remember($cacheKey, now()->addMinutes(2), function () use ($property_id) {
            $select = [
                're_consults.id',
                're_consults.name',
                're_consults.phone',
                're_consults.email',
                're_consults.created_at',
                're_consults.status',
            ];

            $query = Consult::select($select)->Join('re_properties', 're_consults.property_id', '=', 're_properties.id')->where('re_properties.author_id', auth('account')->user()->id)->where('re_consults.status', 'unread');
            if ($property_id != '') {
                $query->where('property_id', $property_id);
            }
            $count = $query->count();
            if ($count <= 0)
                $count = '';
            return $count; //need to implement query here // account properties to where with consults table count
        });
    }

    /**
     * @param int $value
     * @return int
     */
    public function getCreditsAttribute($value)
    {
        return $value ? $value : 0;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'account_id');
    }

    /**
     * @return BelongsToMany
     */
    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 're_account_packages', 'account_id', 'package_id');
    }

    public function posts()
    {

        return $this->hasMany(Property::class, 'author_id');

    }

    public function getPolygon()
    {
        $res = $this->selectRaw('ST_AsGeoJson(agent_area) as poly_coord')->where('id', '=', auth('account')->user()->id)->get();
        if (config('services.agent_area.swap_coordinates')) {
            return $this->swapCoordinates($res[0]->poly_coord);
        }

        return $res[0]->poly_coord;
    }

    public function no_of_listings($id)
    {
        return $this->morphMany(Property::class, 'author')->count('id');
    }

    private function swapCoordinates($geoJson)
    {
        $data = json_decode($geoJson, true);
        if ($data) {
            if ($data['type'] === 'Polygon') {
                foreach ($data['coordinates'] as &$polygon) {
                    foreach ($polygon as &$ring) {
                        $ring = array_reverse($ring);
                    }
                }
            } else if ($data['type'] === 'MultiPolygon') {
                foreach ($data['coordinates'] as &$outerArray) {
                    foreach ($outerArray as &$polygon) {
                        foreach ($polygon as &$ring) {
                            $ring = array_reverse($ring);
                        }
                    }
                }
            }
            return json_encode($data);
        }
    }
}
