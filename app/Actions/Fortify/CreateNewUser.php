<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\RegistrationPolicies;
use Illuminate\Support\Facades\Validator;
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
            ...$this->policies->rules(),
        ];
        Validator::make($input, $rules, [
            'acceptance.accepted' => 'Accept the Terms of Service to create an account.',
            'acknowledgement.accepted' => 'Acknowledge the Privacy Notice to create an account.',
        ])->validate();

        return $this->policies->createAccount($input);
    }
}
