<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class SetupOwnerCommand extends Command
{
    protected $signature = 'resume-studio:setup-owner {--promote-existing : Promote the verified account at the configured email}';

    protected $description = 'Provision the single Resume Studio owner for authenticator enrollment';

    public function handle(): int
    {
        $email = config('resume-studio.owner_email');
        if (! is_string($email) || Validator::make(['email' => $email], ['email' => 'required|email|max:254'])->fails()) {
            $this->error('Configure a valid RESUME_STUDIO_OWNER_EMAIL before provisioning.');

            return self::FAILURE;
        }
        $email = Str::lower($email);
        if (! $this->input->isInteractive() || ! $this->confirm("Provision the only owner for {$email} on ".app()->environment().'?')) {
            return self::FAILURE;
        }
        $existing = User::query()->where('email', $email)->first();
        if ($existing !== null && (! $this->option('promote-existing') || ! $existing->hasVerifiedEmail())) {
            $this->error('An existing account requires verified email and the --promote-existing option.');

            return self::FAILURE;
        }
        $name = $existing->name ?? $this->ask('Owner display name');
        $password = $this->secret('New unique password');
        $validator = Validator::make([
            'name' => $name, 'password' => $password, 'password_confirmation' => $this->secret('Confirm password'),
        ], ['name' => 'required|string|max:120', 'password' => ['required', 'confirmed', Password::min(16)]]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($email, $name, $password, $existing): void {
                $slot = DB::table('developer_owner')->where('id', 1)->lockForUpdate()->first();
                if ($slot === null || $slot->user_id !== null || User::query()->where('role', 'developer')->exists()) {
                    throw new RuntimeException('The owner slot is unavailable.');
                }
                $user = User::query()->where('email', $email)->lockForUpdate()->first();
                if ($user?->id !== $existing?->id || ($user !== null && ($user->role !== 'member' || ! $user->hasVerifiedEmail() || $user->suspended_at !== null))) {
                    throw new RuntimeException('The configured member changed or is ineligible.');
                }
                $user ??= new User;
                $user->forceFill([
                    'name' => $name, 'email' => $email, 'password' => $password,
                    'role' => 'developer', 'email_verified_at' => now(), 'remember_token' => null,
                    'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
                    'google_subject_hash' => null,
                ])->save();
                DB::table('developer_owner')->where('id', 1)->update(['user_id' => $user->id]);
                DB::table('sessions')->where('user_id', $user->id)->delete();
                DB::table('password_reset_tokens')->where('email', $email)->delete();
                $user->passkeys()->delete();
                DB::table('audit_logs')->insert([
                    'actor_id' => null, 'event' => 'developer.provisioned',
                    'target_type' => 'user', 'target_id' => $user->id, 'created_at' => now(),
                ]);
            }, attempts: 3);
        } catch (RuntimeException $exception) {
            // Suppress database failures that could include bound values in their messages.
            $this->error(in_array($exception->getMessage(), ['The owner slot is unavailable.', 'The configured member changed or is ineligible.'], true)
                ? $exception->getMessage() : 'Owner provisioning failed. Verify the database and migrations.');

            return self::FAILURE;
        }

        $this->info('Owner provisioned. Sign in, enroll an authenticator in Settings → Security, then sign out and sign in again.');

        return self::SUCCESS;
    }
}
