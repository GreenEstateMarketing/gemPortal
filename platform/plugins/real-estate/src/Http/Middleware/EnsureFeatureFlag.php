<?php

namespace Botble\RealEstate\Http\Middleware;

use Botble\RealEstate\Supports\FeatureFlag;
use Closure;
use Illuminate\Http\Request;

/**
 * Hides a route group behind a FeatureFlag: 404 while the flag is off.
 * Unlike permissions, this also applies to super admins.
 */
class EnsureFeatureFlag
{
    public function handle(Request $request, Closure $next, string $flag)
    {
        abort_unless(FeatureFlag::enabled($flag), 404);

        return $next($request);
    }
}
