<?php

namespace App\Support;

use App\Models\LegalVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RegistrationPolicies
{
    public const array REQUIRED = [
        'terms' => 'acceptance',
        'privacy' => 'acknowledgement',
    ];

    /** @return Collection<string, LegalVersion> */
    public function current(bool $lock = false): Collection
    {
        if ($lock) {
            // Policy publication must take these same row locks before changing effective versions.
            DB::table('legal_documents')->whereIn('slug', array_keys(self::REQUIRED))
                ->orderBy('slug')->lockForUpdate()->get();
        }

        $versions = LegalVersion::query()->whereIn('document_slug', array_keys(self::REQUIRED))
            ->where('effective_at', '<=', now())->orderByDesc('effective_at')->orderByDesc('id')
            ->get()->unique('document_slug')->keyBy(fn (LegalVersion $version): string => $version->document_slug);

        abort_unless($versions->count() === count(self::REQUIRED), 503);

        return $versions;
    }

    /** @return array<string, array{id: int, version: string, body: string}> */
    public function registrationProps(): array
    {
        return $this->current()->map(fn (LegalVersion $version): array => [
            'id' => $version->id,
            'version' => $version->version,
            'body' => $version->body,
        ])->all();
    }
}
