<?php

namespace App\Actions\Communication;

use App\Enums\ReportStatus;
use App\Models\MessageReport;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Moderator decision on a report: dismiss, or remove the message. Every open report of the same
 * message is closed with the decision. Audited (without the message content).
 */
class ResolveReport
{
    public function __construct(protected DeleteMessage $delete, protected AuditLogger $audit) {}

    public function handle(User $moderator, MessageReport $report, bool $remove, ?string $resolution): void
    {
        Gate::forUser($moderator)->authorize('resolve', $report);

        $data = Validator::make(['resolution' => $resolution], ['resolution' => ['nullable', 'string', 'max:1000']])->validate();

        if ($report->status !== ReportStatus::Open) {
            throw ValidationException::withMessages(['resolution' => __('This report was already handled.')]);
        }

        DB::transaction(function () use ($moderator, $report, $remove, $data) {
            $message = $report->message;

            if ($remove && ! $message->isDeleted()) {
                $this->delete->handle($moderator, $message, authorized: true, reason: 'report:'.$report->reason->value);
            }

            MessageReport::where('message_id', $message->id)->where('status', ReportStatus::Open->value)->update([
                'status' => $remove ? ReportStatus::Actioned->value : ReportStatus::Dismissed->value,
                'reviewed_by' => $moderator->id, 'reviewed_at' => now(), 'resolution' => $data['resolution'] ?? null,
                'updated_at' => now(),
            ]);

            $this->audit->record('communication.report_resolved', $report, [
                'message_id' => $message->id, 'decision' => $remove ? 'removed' : 'dismissed',
            ], $moderator);
        });
    }
}
