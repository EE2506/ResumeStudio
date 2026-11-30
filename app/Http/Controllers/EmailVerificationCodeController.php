<?php

namespace App\Http\Controllers;

use App\Support\EmailVerificationCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EmailVerificationCodeController extends Controller
{
    public function __invoke(Request $request, EmailVerificationCodes $codes): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return to_route('dashboard', status: 303);
        }

        $input = $request->validate([
            'verification_code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ], ['verification_code.regex' => 'Enter the six-digit code from your email.']);

        if (! $codes->redeem($user, $input['verification_code'])) {
            throw ValidationException::withMessages([
                'verification_code' => 'This code is incorrect, expired, or out of attempts. Request a new code if needed.',
            ]);
        }

        $request->session()->regenerate(true);

        return redirect()->intended(route('dashboard'), 303);
    }
}
