<?php

namespace App\Http\Middleware;

use App\Support\DbTranslation\DbTranslator;
use Closure;
use Illuminate\Http\Request;

/**
 * Show database text untranslated (English) on pages where it is edited,
 * e.g. the property wizard and account settings, so a machine translation
 * shown in a form field can never be saved back as the English source.
 */
class DisableDbTranslation
{
    public function handle(Request $request, Closure $next)
    {
        app(DbTranslator::class)->disable();

        return $next($request);
    }
}
