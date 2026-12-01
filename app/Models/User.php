<?php

namespace App\Models;

use App\Support\DeveloperAccess;
use App\Support\EmailVerificationCodes;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $role
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $suspended_at
 * @property string|null $remember_token
 * @property string|null $google_subject_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'google_subject_hash'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected $attributes = ['role' => 'member'];

    public function sendEmailVerificationNotification(): void
    {
        $status = app(EmailVerificationCodes::class)->issue($this);
        if (request()->hasSession()) {
            request()->session()->put('verificationDelivery', $status);
        }
    }

    public function markEmailAsVerified(): bool
    {
        $verifiedAt = now();
        $updated = self::query()->whereKey($this->id)->where('email', $this->email)
            ->whereNull('email_verified_at')->update(['email_verified_at' => $verifiedAt]);
        if ($updated === 1) {
            $this->setAttribute('email_verified_at', $verifiedAt);
        }

        return $updated === 1;
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return 'Normal'|'Plus' */
    public function membershipPlan(): string
    {
        if ($this->role === 'developer') {
            $request = app(Request::class);

            return DeveloperAccess::hasSession($this, $request) && $request->session()->get(DeveloperAccess::MODE_SESSION) !== 'normal' ? 'Plus' : 'Normal';
        }

        return DB::table('user_memberships')->where('user_id', $this->id)->where('plan', 'plus')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()
            ? 'Plus'
            : 'Normal';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
            /* @chisel-2fa */
            'two_factor_confirmed_at' => 'datetime',
            /* @end-chisel-2fa */
        ];
    }
}
