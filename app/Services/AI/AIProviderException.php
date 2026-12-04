<?php

namespace App\Services\AI;

use RuntimeException;

/**
 * Provider failure with a stable code. getMessage() is for logs and the super
 * administrator; users only see the translated text of the code.
 */
class AIProviderException extends RuntimeException
{
    public const UNAVAILABLE = 'unavailable';

    public const TIMEOUT = 'timeout';

    public const MODEL_UNAVAILABLE = 'model_unavailable';

    public const INVALID_RESPONSE = 'invalid_response';

    public const NOT_ALLOWED = 'not_allowed';

    public function __construct(public readonly string $errorCode, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $errorCode);
    }

    /**
     * User-facing explanation of an error code (no infrastructure details).
     */
    public static function describe(?string $code): string
    {
        return match ($code) {
            self::TIMEOUT => __('The assistant took too long to answer. Try a shorter question.'),
            self::MODEL_UNAVAILABLE => __('The selected model is not available. Choose another model or contact an administrator.'),
            'busy' => __('The assistant is busy. Please try again in a few minutes.'),
            'disabled' => __('FreeDev AI is currently disabled.'),
            default => __('The assistant is temporarily unavailable. Please try again later.'),
        };
    }
}
