<?php

namespace App\Actions\Evaluations;

use App\Models\EvaluationTemplate;
use Illuminate\Validation\ValidationException;

class DeleteEvaluationTemplate
{
    public function handle(EvaluationTemplate $template): void
    {
        if ($template->is_default) {
            throw ValidationException::withMessages(['template' => __('The default template cannot be deleted.')]);
        }

        if ($template->evaluations()->exists()) {
            throw ValidationException::withMessages(['template' => __('This template has been used. Archive it instead.')]);
        }

        $template->delete();
    }
}
