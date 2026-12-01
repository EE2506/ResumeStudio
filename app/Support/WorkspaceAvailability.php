<?php

namespace App\Support;

class WorkspaceAvailability
{
    public static function enabled(): bool
    {
        return self::allows(app()->environment(), (bool) config('resume-studio.staging_enabled'), (bool) config('app.debug'));
    }

    public static function allows(string $environment, bool $stagingEnabled, bool $debug): bool
    {
        return in_array($environment, ['local', 'testing'], true)
            || ($environment === 'staging' && $stagingEnabled && ! $debug);
    }
}
