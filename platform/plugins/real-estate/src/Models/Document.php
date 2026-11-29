<?php

namespace Botble\RealEstate\Models;

use Botble\Base\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Document extends BaseModel
{
    use \App\Support\DbTranslation\TranslatesDbContent;

    /**
     * Machine-translated for Urdu visitors (see TranslatesDbContent).
     */
    protected array $dbTranslatable = ['name'];

    protected $table = 'documents';

    protected $fillable = [
        'name',
        'type'
    ];

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_documents', 'document_id', 'category_id');
    }
}