<?php

return [
    'max_request_bytes' => 48 * 1024,
    'max_content_bytes' => 32 * 1024,
    'max_content_characters' => 32 * 1024,
    'retention' => [
        'clean_content_days' => (int) env('ITEM_CONTENT_CLEAN_RETENTION_DAYS', 60),
        'clean_audit_event_days' => (int) env('ITEM_CONTENT_CLEAN_EVENT_RETENTION_DAYS', 120),
        'flagged_content_days' => (int) env('ITEM_CONTENT_FLAGGED_RETENTION_DAYS', 360),
        'flagged_audit_event_days' => (int) env('ITEM_CONTENT_FLAGGED_EVENT_RETENTION_DAYS', 360),
    ],
];
