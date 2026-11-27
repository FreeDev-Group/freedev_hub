<?php

namespace App\Http\Controllers;

use App\Models\Resource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResourceFileController extends Controller
{
    public function __invoke(Resource $resource): StreamedResponse
    {
        Gate::authorize('view', $resource);
        abort_unless($resource->hasFile() && Storage::disk($resource->file_disk)->exists($resource->file_path), 404);

        return Storage::disk($resource->file_disk)->download($resource->file_path, $resource->file_name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
