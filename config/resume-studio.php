<?php

return [
    'owner_email' => env('RESUME_STUDIO_OWNER_EMAIL'),
    'staging_enabled' => (bool) env('RESUME_STUDIO_STAGING_ENABLED', false),
    'staging_access_sha256' => env('RESUME_STUDIO_STAGING_ACCESS_SHA256'),
    'deletion_ledger_path' => env('RESUME_STUDIO_DELETION_LEDGER_PATH'),
    'retention_cleanup_enabled' => (bool) env('RESUME_STUDIO_RETENTION_CLEANUP_ENABLED', false),
];
