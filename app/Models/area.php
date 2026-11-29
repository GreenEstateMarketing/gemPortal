<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class area extends Model
{
    use \App\Support\DbTranslation\TranslatesDbContent;

    /**
     * Machine-translated for Urdu visitors (see TranslatesDbContent).
     */
    protected array $dbTranslatable = ['name'];

    use HasFactory;
    protected $table='areas';
}
