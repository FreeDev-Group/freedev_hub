<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Services\System\SystemSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance mode controlled from General settings. Super administrators keep
 * access (and can sign in); everyone else sees the maintenance page.
 */
class PlatformMaintenance
{
    private const ALWAYS_ALLOWED = ['login', 'login.store', 'logout', 'two-factor.login', 'two-factor.login.store', 'password.confirm', 'password.confirm.store', 'branding.logo'];

    public function __construct(protected SystemSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->get('general.maintenance_enabled')
            || $request->user()?->hasRoleEnum(Role::SuperAdmin)
            || $request->routeIs(...self::ALWAYS_ALLOWED)) {
            return $next($request);
        }

        return response()->view('errors.maintenance', [
            'message' => $this->settings->get('general.maintenance_message'),
        ], 503);
    }
}
