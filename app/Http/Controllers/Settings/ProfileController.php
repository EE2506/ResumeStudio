<?php

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\AccountDeletionLedger;
use App\Support\AccountPrivacy;
use App\Support\DeveloperAccess;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    use PasswordValidationRules;

    private const EXPORT_GRANT = 'profile.export_grant';

    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        Inertia::encryptHistory();

        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'googleAvailable' => GoogleAuthController::available() && $user->role === 'member' && $user->hasVerifiedEmail(),
            'googleConnected' => $user->google_subject_hash !== null,
            'googleStatus' => $request->session()->get('googleStatus'),
            'canExportAccount' => $user->hasVerifiedEmail() && $this->canExport($request),
            'canDeleteAccount' => $user->role === 'member' && $user->hasVerifiedEmail() && AccountDeletionLedger::available(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            abort_if($request->user()->role === 'developer' || DeveloperAccess::isReservedEmail($request->user()->email), 403);
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    public function authorizeExport(Request $request): HttpResponse
    {
        abort_unless($this->canExport($request), 403);
        $request->session()->forget(self::EXPORT_GRANT);
        $request->validate(['current_password' => $this->currentPasswordRules()]);
        $request->session()->put(self::EXPORT_GRANT, [
            'user' => $request->user()->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]);

        return Inertia::location(route('profile.export'));
    }

    public function export(Request $request): StreamedResponse
    {
        $grant = $request->session()->pull(self::EXPORT_GRANT);
        abort_unless($this->canExport($request)
            && ($grant['user'] ?? null) === $request->user()->id
            && ($grant['expires_at'] ?? 0) > now()->timestamp, 403);

        return AccountPrivacy::export($request->user());
    }

    private function canExport(Request $request): bool
    {
        $user = $request->user();

        return $user->role === 'member' || DeveloperAccess::hasSession($user, $request);
    }

    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        AccountPrivacy::delete($request->user(), $request->validated('password'));
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect('/');
    }
}
