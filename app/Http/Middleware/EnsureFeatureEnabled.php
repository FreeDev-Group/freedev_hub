<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use App\Services\System\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('feature:weekly_reports')
 */
class EnsureFeatureEnabled
{
    public function __construct(protected Features $features) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless($this->features->enabled(Feature::from($feature)), 404);

        return $next($request);
    }
}
