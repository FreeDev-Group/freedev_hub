<?php

/*
 * Phase 11 — advanced mentorship management. Thresholds live here (with .env overrides)
 * so they can be tuned per deployment without code changes.
 */
return [
    'onboarding' => [
        // Expected duration of onboarding; later completion is reported as a delay.
        'expected_days' => (int) env('ONBOARDING_EXPECTED_DAYS', 14),
        // First reminder to the mentee, then one per interval while onboarding stays incomplete.
        'reminder_after_days' => (int) env('ONBOARDING_REMINDER_AFTER_DAYS', 3),
        'reminder_interval_days' => (int) env('ONBOARDING_REMINDER_INTERVAL_DAYS', 7),
    ],

    'meetings' => [
        // Reminder lead times in minutes; each participant gets the closest one once per schedule.
        'reminder_minutes' => array_map('intval', explode(',', (string) env('MEETING_REMINDER_MINUTES', '1440,60'))),
        'max_duration_minutes' => (int) env('MEETING_MAX_DURATION_MINUTES', 480),
        'min_duration_minutes' => 15,
    ],

    'action_items' => [
        // Overdue items are announced once per due date during this window (no flood after downtime).
        'overdue_window_days' => (int) env('ACTION_ITEM_OVERDUE_WINDOW_DAYS', 7),
    ],

    /*
     * Engagement indicators are follow-up signals, never competency or performance scores.
     * GitHub activity is not an input.
     */
    'engagement' => [
        // No recorded platform activity for this long → Inactive.
        'inactive_after_days' => (int) env('ENGAGEMENT_INACTIVE_AFTER_DAYS', 21),
        // No recorded platform activity for this long → signal.
        'quiet_after_days' => (int) env('ENGAGEMENT_QUIET_AFTER_DAYS', 7),
        // Missing weekly reports among the last N completed weeks (when the module is enabled).
        'weekly_report_weeks' => (int) env('ENGAGEMENT_WEEKLY_REPORT_WEEKS', 2),
        // Blocked tasks unresolved for this long.
        'blocker_days' => (int) env('ENGAGEMENT_BLOCKER_DAYS', 3),
        // Open development goals not updated for this long.
        'goal_inactive_days' => (int) env('ENGAGEMENT_GOAL_INACTIVE_DAYS', 30),
        // Missed meetings counted over this window.
        'missed_meeting_days' => (int) env('ENGAGEMENT_MISSED_MEETING_DAYS', 30),
        // Training assigned but not started for this long.
        'pending_training_days' => (int) env('ENGAGEMENT_PENDING_TRAINING_DAYS', 14),
        // Number of simultaneous signals that requires a follow-up.
        'follow_up_signals' => (int) env('ENGAGEMENT_FOLLOW_UP_SIGNALS', 3),
        // After a mentor resolves an alert, no new alert at the same or a lower level for this long.
        'alert_cooldown_days' => (int) env('ENGAGEMENT_ALERT_COOLDOWN_DAYS', 7),
    ],
];
