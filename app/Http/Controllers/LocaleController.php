<?php

namespace App\Http\Controllers;

use App\Enums\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    /**
     * Top bar language selector: stores the user's interface language.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::enum(Locale::class)]]);

        $request->user()->forceFill(['locale' => $data['locale']])->save();

        return redirect()->back();
    }
}
