<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Converts between a user's time zone (profile, else the platform's) and the application
 * time zone used for storage.
 */
class UserTime
{
    public const INPUT_FORMAT = 'Y-m-d\TH:i';

    /** A local date-time typed by the user, as an application-time-zone instant. */
    public static function parse(string $value, User $user, string $field = 'starts_at'): Carbon
    {
        try {
            $local = Carbon::createFromFormat(self::INPUT_FORMAT, $value, $user->timezoneName());
        } catch (\Throwable) {
            $local = false;
        }

        if (! $local) {
            throw ValidationException::withMessages([$field => __('Enter a valid date and time.')]);
        }

        return $local->setTimezone(config('app.timezone'));
    }

    public static function local(CarbonInterface $instant, User $user): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone($user->timezoneName());
    }

    /** Value for a datetime-local input in the user's time zone. */
    public static function input(?CarbonInterface $instant, User $user): string
    {
        return $instant ? self::local($instant, $user)->format(self::INPUT_FORMAT) : '';
    }

    /** "Mon, Dec 21, 2026 · 14:00 – 15:00" in the user's time zone. */
    public static function range(CarbonInterface $start, CarbonInterface $end, User $user): string
    {
        $s = self::local($start, $user);
        $e = self::local($end, $user);

        return $s->isoFormat('ddd ll').' · '.$s->format('H:i').' – '.($s->isSameDay($e) ? $e->format('H:i') : $e->isoFormat('ll').' '.$e->format('H:i'));
    }
}
