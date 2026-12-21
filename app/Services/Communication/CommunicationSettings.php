<?php

namespace App\Services\Communication;

use App\Services\System\SystemSettings;

/**
 * Effective communication limits: System → Communication values over config/communication.php.
 */
class CommunicationSettings
{
    public function __construct(private readonly SystemSettings $settings) {}

    public function attachmentMaxKb(): int
    {
        return max(1, (int) $this->settings->get('communication.attachment_max_kb'));
    }

    public function attachmentMaxFiles(): int
    {
        return max(0, (int) $this->settings->get('communication.attachment_max_files'));
    }

    public function attachmentMimes(): string
    {
        return (string) config('communication.attachments.mimes');
    }

    /** 0 = messages are kept until deleted. */
    public function retentionDays(): int
    {
        return max(0, (int) $this->settings->get('communication.retention_days'));
    }

    /** 0 = no limit. */
    public function editWindowMinutes(): int
    {
        return max(0, (int) $this->settings->get('communication.edit_window_minutes'));
    }

    public function presenceEnabled(): bool
    {
        return (bool) $this->settings->get('communication.presence_enabled');
    }

    public function maxLength(): int
    {
        return (int) config('communication.messages.max_length');
    }
}
