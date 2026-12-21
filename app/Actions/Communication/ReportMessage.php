<?php

namespace App\Actions\Communication;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Explicit report by a reader. Moderators then see this message (not the conversation) in
 * Communication → Moderation. One report per reader and message.
 */
class ReportMessage
{
    public function __construct(protected AuditLogger $audit) {}

    public function handle(User $reporter, Message $message, string $reason, ?string $details): MessageReport
    {
        Gate::forUser($reporter)->authorize('report', $message);

        $data = Validator::make(['reason' => $reason, 'details' => $details], [
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:1000'],
        ], [], ['reason' => __('reason'), 'details' => __('details')])->validate();

        if (MessageReport::where('message_id', $message->id)->where('reporter_id', $reporter->id)->exists()) {
            throw ValidationException::withMessages(['reason' => __('You already reported this message.')]);
        }

        $key = "message-reports:{$reporter->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('communication.rate_limits.reports_per_hour'))) {
            throw ValidationException::withMessages(['reason' => __('Too many reports. Try again later.')]);
        }
        RateLimiter::hit($key, 3600);

        $report = MessageReport::create([
            'message_id' => $message->id, 'reporter_id' => $reporter->id,
            'reason' => $data['reason'], 'details' => $data['details'] ?? null, 'status' => ReportStatus::Open,
        ]);

        $this->audit->record('communication.message_reported', $report, ['message_id' => $message->id, 'reason' => $data['reason']], $reporter);

        return $report;
    }
}
