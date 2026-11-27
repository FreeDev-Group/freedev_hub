<?php

namespace App\Actions\Evaluations;

use App\Models\EvaluationTemplate;
use Illuminate\Validation\ValidationException;

class ArchiveEvaluationTemplate
{
    public function handle(EvaluationTemplate $template, bool $archived): void
    {
        if ($archived && $template->is_default) {
            throw ValidationException::withMessages(['template' => __('The default template cannot be archived.')]);
        }

        $template->update(['archived_at' => $archived ? ($template->archived_at ?? now()) : null]);
    }
}
