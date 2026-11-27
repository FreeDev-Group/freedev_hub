<?php

namespace App\Http\Controllers;

use App\Models\SubmissionEvidence;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionEvidenceController extends Controller
{
    public function __invoke(SubmissionEvidence $evidence): StreamedResponse
    {
        abort_unless($evidence->isFile(), 404);
        Gate::authorize('view', $evidence->submission);

        return Storage::disk($evidence->disk)->download($evidence->path, $evidence->original_name);
    }
}
