<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\RegistrationPolicies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private RegistrationPolicies $policies) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $rules = [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ];
        foreach (RegistrationPolicies::REQUIRED as $slug => $type) {
            $rules[$type] = ['accepted'];
            $rules[$slug.'_version'] = ['required', 'integer'];
        }
        Validator::make($input, $rules, [
            'acceptance.accepted' => 'Accept the Terms of Service to create an account.',
            'acknowledgement.accepted' => 'Acknowledge the Privacy Notice to create an account.',
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $versions = $this->policies->current(lock: true);
            foreach ($versions as $slug => $version) {
                if ((int) $input[$slug.'_version'] !== $version->id) {
                    throw ValidationException::withMessages([
                        'policies' => 'The policies changed. Review the current versions before continuing.',
                    ]);
                }
            }

            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
            $recordedAt = now();

            DB::table('user_memberships')->insert([
                'user_id' => $user->id,
                'assigned_at' => $recordedAt,
            ]);
            foreach (RegistrationPolicies::REQUIRED as $slug => $type) {
                DB::table('policy_acceptances')->insert([
                    'user_id' => $user->id,
                    'legal_version_id' => $versions[$slug]->id,
                    'type' => $type,
                    'channel' => 'email',
                    'recorded_at' => $recordedAt,
                ]);
            }

            return $user;
        });
    }
}
