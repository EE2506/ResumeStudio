<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\RegistrationPolicies;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Features;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpFoundation\Response;

class GoogleAuthController extends Controller
{
    private const string FLOW = 'google.flow';

    private const string PENDING = 'google.pending';

    private const int LIFETIME = 600;

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && config('services.google.enabled') === true;
    }

    public static function available(): bool
    {
        return self::enabled()
            && filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    public function redirect(Request $request): Response
    {
        return $this->begin($request);
    }

    public function link(Request $request): Response
    {
        abort_unless(self::available(), 404);
        abort_unless($request->user()->role === 'member' && $request->user()->google_subject_hash === null, 403);

        return $this->begin($request, $request->user()->id);
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::available(), 404);
        $flow = $request->session()->pull(self::FLOW);
        $linking = is_string($flow['user'] ?? null);
        $destination = $linking && $request->user() !== null ? 'profile.edit' : 'login';
        if (
            ! is_array($flow) || $flow['expires'] <= now()->getTimestamp() ||
            $flow['user'] !== $request->user()?->id || $request->filled('error') ||
            ! is_string($request->query('state')) || ! is_string($request->query('code'))
        ) {
            return $this->failed($destination, 'Google sign-in was cancelled or expired. Try again.');
        }

        try {
            $google = $this->provider()->user();
        } catch (InvalidStateException|GuzzleException|\UnexpectedValueException|\TypeError) {
            return $this->failed($destination, 'Google sign-in could not be completed. Try again.');
        }

        $claims = $google instanceof GoogleUser ? $google->getRaw() : [];
        $subject = $claims['sub'] ?? null;
        if (! is_string($subject) || $subject === '' || strlen($subject) > 255) {
            return $this->failed($destination, 'Google did not provide a usable account ID.');
        }
        $hash = hash('sha256', "google:{$subject}");

        if (! $linking && ($existing = User::query()->where('google_subject_hash', $hash)->first())) {
            return $this->signIn($request, $existing);
        }

        $email = Str::lower(trim((string) $google->getEmail()));
        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->failed($destination, 'Google did not provide a usable email address.');
        }

        if ($linking) {
            return $this->finishLink($request->user(), $hash, $email);
        }

        if (! Features::enabled(Features::registration())) {
            return $this->failed('login', 'New account registration is unavailable.');
        }
        if (User::query()->where('email', $email)->exists()) {
            return $this->failed('login', 'Sign in to your existing account first, then link Google from Profile settings.');
        }

        $domain = Str::afterLast($email, '@');
        $verified = ($claims['email_verified'] ?? false) === true
            && ($domain === 'gmail.com' || ($claims['hd'] ?? '') === $domain);
        $request->session()->put(self::PENDING, $this->onboardingCipher()->encryptString(json_encode([
            'hash' => $hash,
            'email' => $email,
            'name' => Str::limit(trim((string) $google->getName()), 255, '') ?: 'Resume Studio member',
            'verified' => $verified,
            'expires' => now()->getTimestamp() + self::LIFETIME,
        ], JSON_THROW_ON_ERROR)));

        return to_route('google.onboarding');
    }

    public function onboarding(Request $request, RegistrationPolicies $policies): InertiaResponse|RedirectResponse
    {
        $identity = $this->pendingIdentity($request);
        if ($identity === null) {
            return $this->failed('login', 'Google onboarding expired. Try signing in again.');
        }

        Inertia::encryptHistory();

        return Inertia::render('auth/GoogleOnboarding', [
            'email' => $identity['email'],
            'policies' => $policies->registrationProps(),
        ]);
    }

    public function register(Request $request, RegistrationPolicies $policies): RedirectResponse
    {
        $identity = $this->pendingIdentity($request);
        if ($identity === null) {
            return $this->failed('login', 'Google onboarding expired. Try signing in again.');
        }
        $input = $request->validate($policies->rules());

        try {
            $user = $policies->createAccount($input + [
                'email' => $identity['email'],
                'name' => $identity['name'],
                'password' => Str::random(64),
            ], $identity['hash'], $identity['verified']);
        } catch (UniqueConstraintViolationException) {
            $request->session()->forget(self::PENDING);

            return $this->failed('login', 'An account already exists. Sign in to continue.');
        }

        $request->session()->forget(self::PENDING);
        event(new Registered($user));

        return $this->signIn($request, $user);
    }

    private function begin(Request $request, ?string $user = null): Response
    {
        abort_unless(self::available(), 404);
        $request->session()->forget(self::PENDING);
        $request->session()->put(self::FLOW, [
            'user' => $user,
            'expires' => now()->getTimestamp() + self::LIFETIME,
        ]);

        return Inertia::location($this->provider()->redirect());
    }

    private function provider(): Provider
    {
        $provider = Socialite::driver('google');
        if ($provider instanceof GoogleProvider) {
            $provider->enablePKCE();
        }

        return $provider;
    }

    private function finishLink(User $user, string $hash, string $email): RedirectResponse
    {
        try {
            $linked = DB::transaction(function () use ($user, $hash, $email): bool {
                $owner = User::query()->lockForUpdate()->findOrFail($user->id);
                if ($owner->role !== 'member' || ! $owner->hasVerifiedEmail() || Str::lower($owner->email) !== $email
                    || ($owner->google_subject_hash !== null && $owner->google_subject_hash !== $hash)) {
                    return false;
                }
                if ($owner->google_subject_hash === $hash) {
                    return true;
                }
                $owner->forceFill(['google_subject_hash' => $hash])->save();
                DB::table('audit_logs')->insert([
                    'actor_id' => $owner->id,
                    'event' => 'security.google_linked',
                    'target_type' => 'user',
                    'target_id' => $owner->id,
                    'created_at' => now(),
                ]);

                return true;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $linked = false;
        }

        if (! $linked) {
            return $this->failed('profile.edit', 'Google could not be linked. Select the Google account that uses your verified email address.');
        }

        return to_route('profile.edit')->with('googleStatus', 'Google account connected.');
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        if ($user->role !== 'member') {
            return $this->failed('login', 'Use your existing sign-in method for this account.');
        }

        $request->session()->forget(['login.id', 'login.remember', 'auth.password_confirmed_at']);
        if ($user->hasEnabledTwoFactorAuthentication()) {
            if (! Features::enabled(Features::twoFactorAuthentication())) {
                return $this->failed('login', 'Use your existing sign-in method for this account.');
            }
            $request->session()->put(['login.id' => $user->id, 'login.remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return to_route('two-factor.login');
        }
        Auth::login($user);
        $request->session()->regenerate(true);

        return $user->hasVerifiedEmail() ? redirect()->intended(route('dashboard')) : to_route('verification.notice');
    }

    /** @return array{email: string, name: string, hash: string, verified: bool, expires: int}|null */
    private function pendingIdentity(Request $request): ?array
    {
        abort_unless(self::available() && Features::enabled(Features::registration()), 404);
        $pending = $request->session()->get(self::PENDING);
        if (! is_string($pending)) {
            return null;
        }
        try {
            $identity = json_decode($this->onboardingCipher()->decryptString($pending), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        return $identity['expires'] > now()->getTimestamp() ? $identity : null;
    }

    private function onboardingCipher(): Encrypter
    {
        return new Encrypter(app(Encrypter::class)->getKey(), 'aes-256-gcm');
    }

    private function failed(string $route, string $message): RedirectResponse
    {
        return to_route($route)->withErrors(['google' => $message]);
    }
}
