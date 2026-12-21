<?php

namespace App\Enums;

enum ReportReason: string
{
    case Harassment = 'harassment';
    case Spam = 'spam';
    case Inappropriate = 'inappropriate';
    case Confidential = 'confidential';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Harassment => __('Harassment or abuse'),
            self::Spam => __('Spam'),
            self::Inappropriate => __('Inappropriate content'),
            self::Confidential => __('Confidential information shared'),
            self::Other => __('Other'),
        };
    }
}
