<?php

namespace App\Http\Controllers;

use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\EmailOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $user = User::where('email', strtolower(trim($credentials['email'])))->first();

        if (! $user || ! $user->password || ! Hash::check($credentials['password'], $user->password)) {
            return back()->withErrors([
                'email' => 'These credentials do not match our records. No password? Use “Email me a login code” below.',
            ])->onlyInput('email');
        }

        if ($user->isBlocked()) {
            return back()->withErrors([
                'email' => 'Your account has been blocked. Please contact support.',
            ])->onlyInput('email');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if ($user->isAdmin() && $request->input('redirect') === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->intended(route('account.orders'));
    }

    /**
     * Email-code sign up. The same page also signs in existing customers,
     * so "login with a code" points here too.
     */
    public function showRegister(Request $request, EmailOtpService $otp)
    {
        return view('auth.register', [
            'pending' => $otp->pending(),
            'loginMode' => $request->routeIs('login.code'),
        ]);
    }

    /**
     * Step 1 (and "Resend code"): email a six-digit code.
     */
    public function sendOtp(Request $request, EmailOtpService $otp)
    {
        if ($request->filled('email')) {
            $data = $request->validate([
                'email' => ['required', 'string', 'email', 'max:255'],
            ], [
                'email.required' => 'Please enter your email address.',
                'email.email' => 'Please enter a valid email address.',
            ]);
            $email = strtolower(trim($data['email']));
        } else {
            // Resend: reuse the address the pending code was sent to.
            $email = $otp->pending()['email'] ?? null;

            if (! $email) {
                throw ValidationException::withMessages(['email' => 'Please enter your email address.']);
            }
        }

        $existing = User::where('email', $email)->first();

        if ($existing?->isBlocked()) {
            throw ValidationException::withMessages(['email' => 'This account has been blocked. Please contact support.']);
        }

        $wait = $otp->waitBeforeSending($email);

        if ($wait > 0) {
            $message = $wait > 90
                ? 'Too many codes requested for this email. Please try again in '.ceil($wait / 60).' minutes.'
                : 'Please wait '.$wait.' seconds before requesting another code.';

            return $this->otpResponse($request, false, $message, ['email' => $email, 'resend_in' => $wait], 429);
        }

        try {
            $otp->send($email);
        } catch (\Throwable $e) {
            Log::error('Sign-in code email failed', ['message' => $e->getMessage()]);

            return $this->otpResponse($request, false, 'We could not send the code right now. Please try again in a minute.', [], 503);
        }

        return $this->otpResponse($request, true, 'We have sent a 6-digit code to '.$email.'.', $otp->pending());
    }

    /**
     * Step 2: check the code, then sign in (creating the account on first use).
     */
    public function verifyOtp(Request $request, EmailOtpService $otp)
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ], [
            'code.required' => 'Please enter the 6-digit code.',
            'code.digits' => 'The code is 6 digits.',
        ]);

        $result = $otp->verify($data['code']);

        if (! $result['ok']) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                    'expired' => $result['expired'] ?? false,
                    'errors' => ['code' => [$result['message']]],
                ], 422);
            }

            return redirect()->route('register')->withErrors(['code' => $result['message']]);
        }

        $email = $result['email'];
        $user = User::where('email', $email)->first();
        $isNew = ! $user;

        if ($isNew) {
            // No name is asked for, so the email stands in until the customer edits their profile.
            $user = User::create([
                'name' => $email,
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
            ]);
        }

        if ($user->isBlocked()) {
            return $this->otpResponse($request, false, 'Your account has been blocked. Please contact support.', [], 403);
        }

        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if ($isNew) {
            try {
                Mail::to($user->email)->send(new WelcomeMail($user));
            } catch (\Throwable $e) {
                Log::error('Welcome email failed', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        $message = $isNew ? 'Welcome to Hillnest! Your account is ready.' : 'Welcome back! You are signed in.';
        // New accounts go shopping; returning customers land on their orders.
        // A page they were sent away from (e.g. checkout) still wins.
        $redirect = $request->session()->pull('url.intended', route($isNew ? 'shop.index' : 'account.orders'));

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'redirect' => $redirect]);
        }

        return redirect()->to($redirect)->with('success', $message);
    }

    /**
     * "Change email": drop the pending code and show step 1 again.
     */
    public function resetOtp(Request $request, EmailOtpService $otp)
    {
        $email = $otp->pending()['email'] ?? null;
        $otp->clear();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('register')->withInput(['email' => $email]);
    }

    private function otpResponse(Request $request, bool $ok, string $message, ?array $extra = [], int $status = 200)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $ok, 'message' => $message] + ($extra ?? []), $status);
        }

        return $ok
            ? redirect()->route('register')->with('status', $message)
            : redirect()->route('register')->withErrors(['email' => $message])->withInput(['email' => $extra['email'] ?? null]);
    }

    public function logout(Request $request)
    {
        $request->session()->forget('impersonator_id');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($data['email']));

        if (User::where('email', $email)->exists()) {
            PasswordBroker::sendResetLink(['email' => $email]);
        }

        return back()->with('status', 'If an account exists for that email, we have sent a password reset link.');
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $status = PasswordBroker::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            return back()->withErrors([
                'email' => 'This password reset link is invalid or has expired. Please request a new one.',
            ]);
        }

        return redirect()->route('login')->with('status', 'Your password has been reset. You can now log in with your new password.');
    }
}
