<?php

namespace App\Http\Controllers;

use App\Services\System\SystemSettings;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the uploaded logo (public: shown on the sign-in page).
 */
class BrandingLogoController extends Controller
{
    public function __invoke(SystemSettings $settings): Response
    {
        $path = $settings->get('general.logo_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'public, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }
}
