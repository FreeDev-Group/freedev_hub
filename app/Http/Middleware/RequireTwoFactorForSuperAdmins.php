<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactorForSuperAdmins
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->hasRoleEnum(Role::SuperAdmin) && ! $user->hasConfirmedTwoFactor()) {
            return redirect()->route('settings.two-factor')
                ->with('status-two-factor', __('Enable two-factor authentication to access System Administration.'));
        }

        return $next($request);
    }
}
