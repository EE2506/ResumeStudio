<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DeveloperAccess
{
    public const string MFA_SESSION = 'developer.mfa';

    public const string MODE_SESSION = 'developer.mode';

    public static function isOwner(User $user): bool
    {
        return $user->role === 'developer' && self::isReservedEmail($user->email)
            && DB::table('developer_owner')->where('id', 1)->where('user_id', $user->id)->exists();
    }

    public static function isReservedEmail(string $email): bool
    {
        $configured = config('resume-studio.owner_email');

        return is_string($configured) && $configured !== '' && Str::lower($email) === Str::lower($configured);
    }

    public static function proof(User $user): string
    {
        return hash('sha256', $user->id.'|'.$user->two_factor_secret.'|'.$user->two_factor_confirmed_at?->getTimestamp());
    }

    public static function hasSession(User $user, Request $request): bool
    {
        return self::isOwner($user) && $user->hasVerifiedEmail() && $user->two_factor_secret !== null
            && $user->two_factor_confirmed_at !== null && $request->hasSession()
            && $request->session()->get(self::MFA_SESSION) === self::proof($user);
    }

    public static function canAccess(User $user, Request $request): bool
    {
        return self::hasSession($user, $request) && $request->session()->get(self::MODE_SESSION, 'developer') === 'developer';
    }
}
