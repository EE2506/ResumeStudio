<?php

namespace App\Support;

use App\Models\LegalVersion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrationPolicies
{
    public const array REQUIRED = [
        'terms' => 'acceptance',
        'privacy' => 'acknowledgement',
    ];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'acceptance' => ['accepted'],
            'acknowledgement' => ['accepted'],
            'terms_version' => ['required', 'integer'],
            'privacy_version' => ['required', 'integer'],
        ];
    }

    /** @param array<string, mixed> $input */
    public function createAccount(array $input, ?string $googleHash = null, bool $verified = false): User
    {
        if (DeveloperAccess::isReservedEmail($input['email'])) {
            throw ValidationException::withMessages(['email' => 'Registration is unavailable for this email.']);
        }

        return DB::transaction(function () use ($input, $googleHash, $verified): User {
            $versions = $this->current(lock: true);
            foreach ($versions as $slug => $version) {
                if ((int) $input[$slug.'_version'] !== $version->id) {
                    throw ValidationException::withMessages([
                        'policies' => 'The policies changed. Review the current versions before continuing.',
                    ]);
                }
            }

            $user = new User(['name' => $input['name'], 'email' => $input['email'], 'password' => $input['password']]);
            $user->forceFill([
                'google_subject_hash' => $googleHash,
                'email_verified_at' => $verified ? now() : null,
            ])->save();
            $recordedAt = now();
            DB::table('user_memberships')->insert(['user_id' => $user->id, 'assigned_at' => $recordedAt]);
            foreach (self::REQUIRED as $slug => $type) {
                DB::table('policy_acceptances')->insert([
                    'user_id' => $user->id,
                    'legal_version_id' => $versions[$slug]->id,
                    'type' => $type,
                    'channel' => $googleHash === null ? 'email' : 'google',
                    'recorded_at' => $recordedAt,
                ]);
            }

            return $user;
        }, attempts: 3);
    }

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
