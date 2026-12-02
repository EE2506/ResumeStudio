<?php

namespace App\Support;

use Illuminate\Support\Str;
use RuntimeException;

class AccountDeletionLedger
{
    public const string MARKER = '.resume-studio-deletions-v1';

    public static function enabled(): bool
    {
        $path = config('resume-studio.deletion_ledger_path');

        return is_string($path) && $path !== '';
    }

    public static function available(): bool
    {
        return self::enabled() && self::directory() !== null;
    }

    public static function contains(string $id): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $directory = self::requireDirectory();

        return Str::isUuid($id) && is_file($directory.DIRECTORY_SEPARATOR.$id.'.deleted');
    }

    public static function record(string $id): void
    {
        if (! Str::isUuid($id)) {
            throw new RuntimeException('Invalid account deletion identifier.');
        }

        $path = self::requireDirectory().DIRECTORY_SEPARATOR.$id.'.deleted';
        $handle = @fopen($path, 'x');
        if ($handle === false) {
            if (is_file($path)) {
                return;
            }
            throw new RuntimeException('Could not record account deletion.');
        }

        // The UUID filename is the tombstone. Write it before the database transaction commits.
        try {
            if (! fflush($handle) || ! fsync($handle)) {
                throw new RuntimeException('Could not sync the account deletion record.');
            }
        } finally {
            fclose($handle);
        }
    }

    /** @return list<string> */
    public static function ids(): array
    {
        $directory = self::requireDirectory();
        $files = scandir($directory);
        if ($files === false) {
            throw new RuntimeException('Could not read the account deletion ledger.');
        }

        $ids = [];
        foreach ($files as $filename) {
            if (in_array($filename, ['.', '..', self::MARKER], true)) {
                continue;
            }
            $id = Str::beforeLast($filename, '.deleted');
            if (! str_ends_with($filename, '.deleted') || ! Str::isUuid($id)
                || ! is_file($directory.DIRECTORY_SEPARATOR.$filename)) {
                throw new RuntimeException('Unexpected file in the account deletion ledger.');
            }
            $ids[] = $id;
        }

        return $ids;
    }

    private static function requireDirectory(): string
    {
        return self::directory() ?? throw new RuntimeException('The independent account deletion ledger is unavailable.');
    }

    private static function directory(): ?string
    {
        $path = config('resume-studio.deletion_ledger_path');
        $directory = is_string($path) && $path !== '' ? realpath($path) : false;
        if ($directory === false || ! is_dir($directory) || ! is_readable($directory) || ! is_writable($directory)) {
            return null;
        }
        $normalized = str_replace('\\', '/', $directory);
        $public = str_replace('\\', '/', realpath(public_path()) ?: public_path());
        if (str_starts_with(strtolower($normalized.'/'), strtolower($public.'/'))
            || preg_match('~(?:^|/)public_html(?:/|$)~i', $normalized)) {
            return null;
        }

        return is_file($directory.DIRECTORY_SEPARATOR.self::MARKER) ? $directory : null;
    }
}
