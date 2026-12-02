<?php

namespace App\Http\Controllers;

use App\Actions\Users\ActivateAccount;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Invitation links: the invited person chooses a password, which activates the account.
 */
class AccountActivationController extends Controller
{
    public function show(Request $request, ActivateAccount $activation, string $token): View
    {
        $email = (string) $request->query('email', '');
        $user = $email !== '' ? $activation->pendingUser($email, $token) : null;

        if ($user) {
            app()->setLocale($user->locale);
        }

        return view('auth.activate-account', ['user' => $user, 'token' => $token, 'email' => $email]);
    }

    public function store(Request $request, ActivateAccount $activation): RedirectResponse
    {
        $user = $activation->handle($request->only('email', 'token', 'password', 'password_confirmation'));

        app()->setLocale($user->locale);

        return redirect()->route('login')->with('status', __('Your account is activated. You can now log in with your new password.'));
    }
}
