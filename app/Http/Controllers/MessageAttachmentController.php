<?php

namespace App\Http\Controllers;

use App\Models\MessageAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Message files are on the private disk. Images may be shown inline (with `?inline=1`), every other
 * type is always downloaded; `nosniff` and a sandboxing CSP stop the browser from executing them.
 */
class MessageAttachmentController extends Controller
{
    public function __invoke(MessageAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=0, no-store',
        ];

        if ($attachment->isImage() && request()->boolean('inline')) {
            return $disk->response($attachment->path, $attachment->original_name, $headers + ['Content-Type' => $attachment->mime_type]);
        }

        return $disk->download($attachment->path, $attachment->original_name, $headers);
    }
}
