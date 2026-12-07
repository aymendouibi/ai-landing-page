<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    /**
     * POST /api/v1/auth/forgot-password
     *
     * Always answers the same way whether or not the email exists, so the endpoint
     * cannot be used to discover which addresses have accounts.
     */
    public function sendResetLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        if (! $this->mailIsDeliverable()) {
            return response()->json([
                'message' => 'Password reset by email is not available right now. Please contact support.',
                'code' => 'mail_unavailable',
            ], 503);
        }

        Password::sendResetLink(['email' => strtolower(trim($validated['email']))]);

        return response()->json([
            'message' => 'If an account exists for this email, a password reset link has been sent.',
        ]);
    }

    /** GET /reset-password/{token} */
    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /** POST /reset-password */
    public function reset(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            [
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();
                // Sign out every device that used the old password.
                $user->tokens()->delete();
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => __($status)]);
        }

        return view('auth.reset-password', ['done' => true]);
    }

    /** The default "log"/"array" mailers never deliver anything to a real inbox. */
    protected function mailIsDeliverable(): bool
    {
        if (! app()->isProduction()) {
            return true;
        }

        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }
}
