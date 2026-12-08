<?php

return [
    'max_request_bytes' => 96 * 1024,
    'max_content_bytes' => 32 * 1024,
    'max_content_characters' => 32 * 1024,
    'outbox' => [
        'batch_size' => (int) env('ITEM_CONTENT_OUTBOX_BATCH_SIZE', 100),
        'max_attempts' => (int) env('ITEM_CONTENT_OUTBOX_MAX_ATTEMPTS', 10),
        'queue_start_timeout_minutes' => (int) env('ITEM_CONTENT_OUTBOX_QUEUE_START_TIMEOUT_MINUTES', 5),
        'stuck_after_minutes' => (int) env('ITEM_CONTENT_OUTBOX_STUCK_AFTER_MINUTES', 15),
        'pending_alert_minutes' => (int) env('ITEM_CONTENT_PENDING_ALERT_MINUTES', 10),
        'repeated_failure_attempts' => (int) env('ITEM_CONTENT_REPEATED_FAILURE_ATTEMPTS', 3),
        'retry_base_seconds' => (int) env('ITEM_CONTENT_OUTBOX_RETRY_BASE_SECONDS', 5),
        'retry_max_seconds' => (int) env('ITEM_CONTENT_OUTBOX_RETRY_MAX_SECONDS', 900),
    ],
    'openai' => [
        'enabled' => (bool) env('ITEM_CONTENT_OPENAI_ENABLED', false),
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('ITEM_CONTENT_OPENAI_MODEL', 'omni-moderation-latest'),
        'timeout_seconds' => (int) env('ITEM_CONTENT_OPENAI_TIMEOUT_SECONDS', 10),
        'categories' => [
            'harassment' => 'medium',
            'harassment/threatening' => 'high',
            'hate' => 'high',
            'hate/threatening' => 'critical',
            'illicit' => 'medium',
            'illicit/violent' => 'high',
            'self-harm' => 'high',
            'self-harm/instructions' => 'critical',
            'self-harm/intent' => 'critical',
            'sexual' => 'medium',
            'sexual/minors' => 'critical',
            'violence' => 'high',
            'violence/graphic' => 'critical',
        ],
    ],
    'retention' => [
        'clean_content_days' => (int) env('ITEM_CONTENT_CLEAN_RETENTION_DAYS', 60),
        'clean_audit_event_days' => (int) env('ITEM_CONTENT_CLEAN_EVENT_RETENTION_DAYS', 120),
        'flagged_content_days' => (int) env('ITEM_CONTENT_FLAGGED_RETENTION_DAYS', 360),
        'flagged_audit_event_days' => (int) env('ITEM_CONTENT_FLAGGED_EVENT_RETENTION_DAYS', 360),
    ],
];
