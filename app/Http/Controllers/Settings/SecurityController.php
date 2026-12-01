<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Models\User;
use App\Support\DeveloperAccess;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use stdClass;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $owner = $request->user()->role === 'developer';
        $props = [
            /* @chisel-2fa */
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'twoFactorRequired' => $owner,
            'showRecoveryCodes' => ! $owner || DeveloperAccess::hasSession($request->user(), $request),
            /* @end-chisel-2fa */
            /* @chisel-passkeys */
            'canManagePasskeys' => ! $owner && Features::canManagePasskeys(),
            'passkeys' => ! $owner && Features::canManagePasskeys()
                ? $request->user()
                    ->passkeys()
                    ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                    ->latest()
                    ->get()
                    ->map(fn ($passkey) => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'authenticator' => $passkey->authenticator,
                        'created_at_diff' => $passkey->created_at->diffForHumans(),
                        'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
                    ])
                    ->values()
                    ->all()
                : [],
            /* @end-chisel-passkeys */
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'sessions' => $this->supportsSessionManagement()
                ? $this->activeSessionPage($request->user(), $request->session()->getId())
                : null,
        ];

        /* @chisel-2fa */
        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();

            $props['twoFactorEnabled'] = $request->user()->hasEnabledTwoFactorAuthentication();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
        /* @end-chisel-2fa */

        Inertia::encryptHistory();

        return Inertia::render('settings/Security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }

    public function revokeSessions(Request $request): RedirectResponse
    {
        abort_unless($this->supportsSessionManagement(), 404);
        $input = $request->validate([
            'scope' => ['required', Rule::in(['one', 'others'])],
            'session' => ['exclude_unless:scope,one', 'required', 'string', 'max:512'],
        ]);
        $bulk = $input['scope'] === 'others';
        try {
            $sessionId = $bulk ? null : Crypt::decryptString($input['session']);
        } catch (DecryptException) {
            throw ValidationException::withMessages(['session' => 'This session is no longer available.']);
        }

        $user = $request->user();
        $currentId = $request->session()->getId();
        DB::transaction(function () use ($user, $currentId, $sessionId, $bulk): void {
            $owner = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $sessions = $this->userSessions($owner)->where('id', '<>', $currentId);
            $removed = $bulk ? $sessions->delete() : $sessions->where('id', $sessionId)->delete();

            if ($removed === 0 && ! $bulk) {
                throw ValidationException::withMessages(['session' => 'This session is no longer available.']);
            }

            if ($removed > 0 || $owner->getRememberToken() !== null) {
                // Laravel shares one remember-me token across devices. Rotate it so a revoked browser cannot sign itself back in.
                $owner->setRememberToken(Str::random(60));
                $owner->save();

                DB::table('audit_logs')->insert([
                    'actor_id' => $owner->id,
                    'event' => $bulk ? 'security.other_sessions_revoked' : 'security.session_revoked',
                    'target_type' => 'user',
                    'target_id' => $owner->id,
                    'created_at' => now(),
                ]);
            }
        }, attempts: 3);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $bulk ? 'Other sessions signed out.' : 'Session signed out.',
        ]);

        return to_route('security.edit', status: 303);
    }

    private function supportsSessionManagement(): bool
    {
        $connection = config('session.connection');

        return config('session.driver') === 'database'
            && ($connection === null || $connection === config('database.default'));
    }

    private function userSessions(User $user): Builder
    {
        return DB::table(config('session.table'))->where('user_id', $user->id);
    }

    /** @return array{data: list<array<string, mixed>>, next_page_url: ?string, prev_page_url: ?string} */
    private function activeSessionPage(User $user, string $currentId): array
    {
        $page = $this->userSessions($user)
            ->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$currentId])
            ->orderByDesc('last_activity')->orderBy('id')
            ->simplePaginate(20, ['id', 'user_agent', 'ip_address', 'last_activity'], 'sessions_page');

        return [
            'data' => array_map(fn (stdClass $session) => $this->describeSession($session, $currentId), array_values($page->items())),
            'next_page_url' => $page->nextPageUrl(),
            'prev_page_url' => $page->previousPageUrl(),
        ];
    }

    /** @return array{handle: ?string, current: bool, device: string, browser: string, platform: string, ip: ?string, lastActivity: int} */
    private function describeSession(stdClass $session, string $currentId): array
    {
        $agent = (string) $session->user_agent;
        $current = $session->id === $currentId;

        return [
            'handle' => $current ? null : Crypt::encryptString($session->id),
            'current' => $current,
            'device' => match (true) {
                Str::contains($agent, ['iPad', 'Tablet']), Str::contains($agent, 'Android') && ! Str::contains($agent, 'Mobile') => 'Tablet',
                Str::contains($agent, ['Mobile', 'iPhone', 'Android']) => 'Phone',
                Str::contains($agent, ['Windows NT', 'Macintosh', 'CrOS', 'Linux']) => 'Computer',
                default => 'Unknown device',
            },
            'browser' => match (true) {
                Str::contains($agent, ['Edg/', 'EdgA/', 'EdgiOS/']) => 'Edge',
                Str::contains($agent, ['OPR/', 'Opera/']) => 'Opera',
                Str::contains($agent, ['Firefox/', 'FxiOS/']) => 'Firefox',
                Str::contains($agent, ['Chrome/', 'CriOS/']) => 'Chrome',
                Str::contains($agent, 'Safari/') => 'Safari',
                default => 'Unknown browser',
            },
            'platform' => match (true) {
                Str::contains($agent, 'Android') => 'Android',
                Str::contains($agent, ['iPhone', 'iPod', 'iPad']) => 'iOS',
                Str::contains($agent, 'Windows') => 'Windows',
                Str::contains($agent, 'CrOS') => 'ChromeOS',
                Str::contains($agent, ['Macintosh', 'Mac OS X']) => 'macOS',
                Str::contains($agent, 'Linux') => 'Linux',
                default => 'Unknown OS',
            },
            'ip' => $session->ip_address,
            'lastActivity' => (int) $session->last_activity,
        ];
    }
}
