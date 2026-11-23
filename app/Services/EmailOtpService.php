<?php

namespace App\Services;

use App\Mail\LoginOtpMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One-time sign-in codes sent by email. The pending code lives in the
 * session, so only the browser that asked for it can use it.
 */
class EmailOtpService
{
    public const SESSION_KEY = 'email_otp';

    public const CODE_TTL = 600;          // a code works for 10 minutes

    public const RESEND_AFTER = 60;       // seconds before another code can be sent

    public const MAX_ATTEMPTS = 5;        // wrong guesses allowed per code

    public const MAX_SENDS_PER_HOUR = 5;  // per email address, across all browsers

    /**
     * Pending state for the view and the JSON responses, or null.
     *
     * @return array{email: string, resend_in: int, expires_in: int}|null
     */
    public function pending(): ?array
    {
        $state = session(self::SESSION_KEY);

        if (! is_array($state) || empty($state['email'])) {
            return null;
        }

        return [
            'email' => $state['email'],
            'resend_in' => max(0, $state['sent_at'] + self::RESEND_AFTER - now()->getTimestamp()),
            'expires_in' => max(0, $state['expires_at'] - now()->getTimestamp()),
        ];
    }

    /**
     * Seconds the caller still has to wait before a code can go to this email.
     */
    public function waitBeforeSending(string $email): int
    {
        $state = session(self::SESSION_KEY);

        if (is_array($state) && ($state['email'] ?? null) === $email) {
            $wait = $state['sent_at'] + self::RESEND_AFTER - now()->getTimestamp();

            if ($wait > 0) {
                return $wait;
            }
        }

        $key = $this->emailKey($email);

        if (RateLimiter::tooManyAttempts($key, self::MAX_SENDS_PER_HOUR)) {
            return RateLimiter::availableIn($key);
        }

        return 0;
    }

    /**
     * Generate a code, email it, and remember it. Throws if the mail fails,
     * in which case nothing is stored.
     */
    public function send(string $email): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Mail::to($email)->send(new LoginOtpMail($code, intdiv(self::CODE_TTL, 60)));

        RateLimiter::hit($this->emailKey($email), 3600);

        session([self::SESSION_KEY => [
            'email' => $email,
            'hash' => $this->hash($email, $code),
            'sent_at' => now()->getTimestamp(),
            'expires_at' => now()->getTimestamp() + self::CODE_TTL,
            'attempts' => 0,
        ]]);
    }

    /**
     * Check a code. Returns the verified email on success; otherwise an
     * error message the user can act on.
     *
     * @return array{ok: true, email: string}|array{ok: false, message: string, expired?: bool}
     */
    public function verify(string $code): array
    {
        $state = session(self::SESSION_KEY);

        if (! is_array($state) || empty($state['email'])) {
            return ['ok' => false, 'expired' => true, 'message' => 'Your code has expired. Please request a new one.'];
        }

        if (now()->getTimestamp() > $state['expires_at']) {
            return ['ok' => false, 'expired' => true, 'message' => 'This code has expired. Tap “Resend code” to get a new one.'];
        }

        if ($state['attempts'] >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'expired' => true, 'message' => 'Too many wrong attempts. Please request a new code.'];
        }

        if (! hash_equals($state['hash'], $this->hash($state['email'], $code))) {
            $state['attempts']++;
            session([self::SESSION_KEY => $state]);
            $left = self::MAX_ATTEMPTS - $state['attempts'];

            if ($left <= 0) {
                return ['ok' => false, 'expired' => true, 'message' => 'Too many wrong attempts. Please request a new code.'];
            }

            return ['ok' => false, 'message' => 'Incorrect code. '.$left.' '.($left === 1 ? 'attempt' : 'attempts').' left.'];
        }

        session()->forget(self::SESSION_KEY);

        return ['ok' => true, 'email' => $state['email']];
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    private function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, (string) config('app.key'));
    }

    private function emailKey(string $email): string
    {
        return 'otp-email:'.sha1($email);
    }
}
