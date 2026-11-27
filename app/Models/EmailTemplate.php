<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'subject', 'body', 'updated_by'])]
class EmailTemplate extends Model
{
    /**
     * Editable templates with their default content and placeholders.
     *
     * @return array<string, array{label: string, subject: string, body: string, placeholders: list<string>}>
     */
    public static function definitions(): array
    {
        return [
            'password_reset' => [
                'label' => __('Password reset and account invitation'),
                'subject' => 'Set your :app password',
                'body' => "Hello :name,\n\nUse the link below to choose your password. It expires in :expires minutes.\n\n:url\n\nIf you did not expect this email, you can ignore it.",
                'placeholders' => [':name', ':app', ':url', ':expires'],
            ],
            'test_email' => [
                'label' => __('SMTP test email'),
                'subject' => ':app test email',
                'body' => "Hello :name,\n\nThis message confirms that :app can send email with the current SMTP configuration.",
                'placeholders' => [':name', ':app'],
            ],
        ];
    }

    /**
     * @param  array<string, string>  $replace
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function render(string $key, array $replace): array
    {
        $definition = self::definitions()[$key];
        $template = self::where('key', $key)->first();
        $swap = fn (string $text) => strtr($text, $replace);

        return [
            'subject' => $swap($template?->subject ?? $definition['subject']),
            'paragraphs' => array_values(array_filter(array_map('trim', preg_split("/\n\s*\n/", $swap($template?->body ?? $definition['body']))))),
        ];
    }
}
