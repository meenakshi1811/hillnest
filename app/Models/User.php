<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Mail\ResetPasswordMail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'google_id',
        'password',
        'is_admin',
        'is_blocked',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_blocked' => 'boolean',
            'marketing_unsubscribed_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function coupons()
    {
        return $this->hasMany(Coupon::class);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function isBlocked(): bool
    {
        return (bool) $this->is_blocked;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits !== '' ? $digits : null;
    }

    public function loginIdentifier(): string
    {
        return $this->email ?? $this->phone ?? '';
    }

    public function contactDisplay(): string
    {
        $parts = array_filter([$this->email, $this->phone]);

        return $parts !== [] ? implode(' · ', $parts) : '—';
    }

    /**
     * Email sign-ups start with their email address as the name until they add one.
     */
    public function hasRealName(): bool
    {
        $name = trim((string) $this->name);

        return $name !== '' && ! str_contains($name, '@');
    }

    /**
     * Name for greetings: the real name, or the part of the email before "@".
     */
    public function displayName(): string
    {
        if ($this->hasRealName()) {
            return trim($this->name);
        }

        $source = (string) ($this->email ?: $this->name);

        return (str_contains($source, '@') ? strstr($source, '@', true) : $source) ?: 'Customer';
    }

    /**
     * First name plus last-name initial, e.g. "Sudesh S."
     */
    public function publicDisplayName(): string
    {
        $name = trim((string) $this->name);

        // Email sign-ups start with their email as the name; never show the address publicly.
        if (str_contains($name, '@')) {
            $name = strstr($name, '@', true);
        }

        if ($name === '') {
            return 'Customer';
        }

        $parts = preg_split('/\s+/u', $name) ?: [];
        $first = $parts[0];

        if (count($parts) === 1) {
            $length = mb_strlen($first);

            if ($length <= 2) {
                return $first;
            }

            return mb_substr($first, 0, 1).str_repeat('*', $length - 1);
        }

        $initials = array_map(
            fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)).'.',
            array_slice($parts, 1)
        );

        return $first.' '.implode(' ', $initials);
    }

    public function sendPasswordResetNotification($token): void
    {
        if (! $this->email) {
            return;
        }

        Mail::to($this->email)->send(new ResetPasswordMail($this, $token));
    }
}
