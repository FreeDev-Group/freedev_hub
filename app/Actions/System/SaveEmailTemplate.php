<?php

namespace App\Actions\System;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveEmailTemplate
{
    public function __construct(protected AuditLogger $audit) {}

    public function handle(User $actor, string $key, string $subject, string $body): EmailTemplate
    {
        $definition = EmailTemplate::definitions()[$key] ?? throw ValidationException::withMessages(['template' => __('Unknown template.')]);

        Validator::make(compact('subject', 'body'), [
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ])->validate();

        if (in_array(':url', $definition['placeholders'], true) && ! str_contains($body, ':url')) {
            throw ValidationException::withMessages(['body' => __('The body must contain the :url placeholder.', ['url' => ':url'])]);
        }

        $template = EmailTemplate::updateOrCreate(['key' => $key], ['subject' => $subject, 'body' => $body, 'updated_by' => $actor->id]);
        $this->audit->record('mail.template_updated', $template, ['key' => $key], $actor);

        return $template;
    }
}
