<?php

namespace App\Support;

use App\Mail\EmailVerificationCode;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailVerificationCodes
{
    private const int EXPIRY_SECONDS = 300;

    private const int RESEND_SECONDS = 60;

    private const int MAX_ATTEMPTS = 5;

    private const int MAX_SENDS = 5;

    public function issue(User $user): string
    {
        $mailer = config('mail.default');
        // The log and failover mailers can write the complete message body to disk.
        if ($mailer !== 'smtp' && ! ($mailer === 'array' && app()->environment('local', 'testing'))) {
            return 'verification-delivery-unavailable';
        }

        $generation = bin2hex(random_bytes(16));
        $result = DB::transaction(function () use ($user, $generation): array|string {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($owner->hasVerifiedEmail()) {
                return 'verification-already-complete';
            }

            $now = now()->getTimestamp();
            $codes = DB::table('email_verification_codes');
            $previous = $codes->where('user_id', $owner->id)->first();
            $history = $previous ? json_decode($previous->send_history, true, flags: JSON_THROW_ON_ERROR) : [];
            $recent = array_values(array_filter($history, fn (int $sentAt): bool => $sentAt > $now - 3600));

            if (count($recent) >= self::MAX_SENDS) {
                return 'verification-hourly-limit';
            }
            if ($recent !== [] && max($recent) > $now - self::RESEND_SECONDS) {
                return 'verification-cooldown';
            }
            do {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while ($previous && hash_equals($previous->digest, $this->digest($owner, $previous->generation, $code)));

            DB::table('email_verification_codes')->updateOrInsert(['user_id' => $owner->id], [
                'generation' => $generation,
                'digest' => $this->digest($owner, $generation, $code),
                'expires_at' => $now + self::EXPIRY_SECONDS,
                'attempts' => 0,
                'send_history' => json_encode([...$recent, $now], JSON_THROW_ON_ERROR),
                'consumed_at' => null,
            ]);

            return ['email' => $owner->email, 'code' => $code];
        }, attempts: 3);

        if (is_string($result)) {
            return $result;
        }

        try {
            Mail::mailer($mailer)->to($result['email'])->send(new EmailVerificationCode($result['code']));

            return 'verification-code-sent';
        } catch (TransportExceptionInterface) {
            // Transport exception details can contain credentials or message data.
        }

        DB::table('email_verification_codes')->where('user_id', $user->id)->where('generation', $generation)
            ->update(['consumed_at' => now()->getTimestamp()]);

        return 'verification-delivery-failed';
    }

    public function redeem(User $user, #[SensitiveParameter] string $code): bool
    {
        $verified = DB::transaction(function () use ($user, $code): ?User {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($owner->hasVerifiedEmail()) {
                return null;
            }

            $query = DB::table('email_verification_codes')->where('user_id', $owner->id);
            $challenge = $query->first();
            $now = now()->getTimestamp();
            if (! $challenge || $challenge->consumed_at !== null || $challenge->expires_at <= $now || $challenge->attempts >= self::MAX_ATTEMPTS) {
                return null;
            }

            if (! hash_equals($challenge->digest, $this->digest($owner, $challenge->generation, $code))) {
                $query->increment('attempts');

                return null;
            }

            $query->update(['consumed_at' => $now]);

            return $owner->markEmailAsVerified() ? $owner : null;
        }, attempts: 3);

        if ($verified === null) {
            return false;
        }

        event(new Verified($verified));

        return true;
    }

    private function digest(User $user, string $generation, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', "signup-email:{$user->id}:{$user->email}:{$generation}:{$code}", app(Encrypter::class)->getKey());
    }
}
