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
        return self::has($id, 'deleted');
    }

    public static function record(string $id): void
    {
        self::write($id, 'deleted');
    }

    public static function documentDeleted(string $id): bool
    {
        return self::has($id, 'document-deleted');
    }

    public static function recordDocument(string $id): void
    {
        self::write($id, 'document-deleted');
    }

    public static function shareRevoked(string $hash): bool
    {
        return self::has($hash, 'share-revoked');
    }

    public static function recordShare(string $hash): void
    {
        self::write($hash, 'share-revoked');
    }

    private static function has(string $id, string $kind): bool
    {
        return self::enabled() && is_file(self::path($id, $kind));
    }

    private static function write(string $id, string $kind): void
    {
        $path = self::path($id, $kind);
        $handle = @fopen($path, 'x');
        if ($handle === false) {
            if (is_file($path)) {
                return;
            }
            throw new RuntimeException('Could not save the recovery record.');
        }

        // Write the recovery record before the database transaction commits.
        try {
            if (! fflush($handle) || ! fsync($handle)) {
                throw new RuntimeException('Could not sync the recovery record.');
            }
        } finally {
            fclose($handle);
        }
    }

    /** @return array{deleted: list<string>, document-deleted: list<string>, share-revoked: list<string>} */
    public static function entries(): array
    {
        $directory = self::requireDirectory();
        $files = scandir($directory);
        if ($files === false) {
            throw new RuntimeException('Could not read the account deletion ledger.');
        }

        $entries = ['deleted' => [], 'document-deleted' => [], 'share-revoked' => []];
        foreach ($files as $filename) {
            if (in_array($filename, ['.', '..', self::MARKER], true)) {
                continue;
            }
            [$id, $kind] = array_pad(explode('.', $filename, 2), 2, '');
            if (! isset($entries[$kind]) || ! self::valid($id, $kind)
                || ! is_file($directory.DIRECTORY_SEPARATOR.$filename)) {
                throw new RuntimeException('Unexpected file in the recovery ledger.');
            }
            $entries[$kind][] = $id;
        }

        return $entries;
    }

    private static function valid(string $id, string $kind): bool
    {
        return $kind === 'share-revoked' ? preg_match('/\A[a-f0-9]{64}\z/', $id) === 1 : Str::isUuid($id);
    }

    private static function path(string $id, string $kind): string
    {
        if (! self::valid($id, $kind)) {
            throw new RuntimeException('Invalid recovery record identifier.');
        }

        return self::requireDirectory().DIRECTORY_SEPARATOR.$id.'.'.$kind;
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
