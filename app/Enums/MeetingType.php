<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum MeetingType: string implements HasBadge
{
    case OneOnOne = 'one_on_one';
    case Group = 'group';
    case TechnicalReview = 'technical_review';
    case ProgressReview = 'progress_review';
    case TrainingSession = 'training_session';
    case CareerGuidance = 'career_guidance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::OneOnOne => __('One-on-one mentoring'),
            self::Group => __('Group mentoring'),
            self::TechnicalReview => __('Technical review'),
            self::ProgressReview => __('Progress review'),
            self::TrainingSession => __('Training session'),
            self::CareerGuidance => __('Career guidance'),
            self::Other => __('Other'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::OneOnOne => 'blue',
            self::Group => 'violet',
            self::TechnicalReview => 'sky',
            self::ProgressReview => 'emerald',
            self::TrainingSession => 'amber',
            self::CareerGuidance => 'pink',
            self::Other => 'zinc',
        };
    }
}
