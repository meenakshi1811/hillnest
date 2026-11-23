<?php

namespace Tests\Feature;

use App\Mail\LoginOtpMail;
use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\EmailOtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class EmailOtpTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'new.customer@example.com';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('otp-email:'.sha1(self::EMAIL));
    }

    private function sendCode(string $email = self::EMAIL)
    {
        return $this->postJson(route('register.otp.send'), ['email' => $email]);
    }

    private function sentCode(): string
    {
        $code = null;
        Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    private function wrongCode(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    public function test_register_page_shows_email_step(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Send code')
            ->assertDontSee('Confirm password');
    }

    public function test_sending_a_code_emails_six_digits(): void
    {
        $this->sendCode('  New.Customer@Example.com ')
            ->assertOk()
            ->assertJson(['success' => true, 'email' => self::EMAIL, 'resend_in' => 60]);

        Mail::assertSent(LoginOtpMail::class, fn ($mail) => $mail->hasTo(self::EMAIL) && preg_match('/^\d{6}$/', $mail->code));
    }

    public function test_invalid_email_is_rejected(): void
    {
        $this->postJson(route('register.otp.send'), ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        Mail::assertNothingSent();
    }

    public function test_correct_code_creates_account_named_after_email_and_logs_in(): void
    {
        $this->sendCode();

        $this->postJson(route('register.otp.verify'), ['code' => $this->sentCode()])
            ->assertOk()
            ->assertJson(['success' => true, 'redirect' => route('shop.index')]);

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertSame(self::EMAIL, $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Mail::assertSent(WelcomeMail::class);
        $this->assertSame('n'.str_repeat('*', 11), $user->publicDisplayName());
    }

    public function test_existing_customer_is_signed_in_without_a_duplicate_account(): void
    {
        $existing = User::factory()->create(['email' => self::EMAIL, 'name' => 'Asha Rana']);

        $this->sendCode();
        $this->postJson(route('register.otp.verify'), ['code' => $this->sentCode()])
            ->assertOk()
            ->assertJson(['redirect' => route('account.orders')]);

        $this->assertAuthenticatedAs($existing);
        $this->assertSame(1, User::where('email', self::EMAIL)->count());
        $this->assertSame('Asha Rana', $existing->fresh()->name);
        Mail::assertNotSent(WelcomeMail::class);
    }

    public function test_wrong_code_shows_error_and_counts_down_attempts(): void
    {
        $this->sendCode();
        $wrong = $this->wrongCode($this->sentCode());

        $this->postJson(route('register.otp.verify'), ['code' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Incorrect code. 4 attempts left.');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    public function test_code_stops_working_after_five_wrong_attempts(): void
    {
        $this->sendCode();
        $code = $this->sentCode();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('register.otp.verify'), ['code' => $this->wrongCode($code)])->assertStatus(422);
        }

        $this->postJson(route('register.otp.verify'), ['code' => $code])
            ->assertStatus(422)
            ->assertJson(['expired' => true]);

        $this->assertGuest();
    }

    public function test_expired_code_is_rejected(): void
    {
        $this->sendCode();
        $code = $this->sentCode();

        $this->travel(EmailOtpService::CODE_TTL + 1)->seconds();

        $this->postJson(route('register.otp.verify'), ['code' => $code])
            ->assertStatus(422)
            ->assertJson(['expired' => true]);

        $this->assertGuest();
    }

    public function test_code_cannot_be_reused(): void
    {
        $this->sendCode();
        $code = $this->sentCode();
        $this->postJson(route('register.otp.verify'), ['code' => $code])->assertOk();

        auth()->logout();

        $this->postJson(route('register.otp.verify'), ['code' => $code])->assertStatus(422);
    }

    public function test_resend_waits_sixty_seconds_then_sends_a_new_code(): void
    {
        $this->sendCode();

        $this->postJson(route('register.otp.send'))
            ->assertStatus(429)
            ->assertJsonPath('email', self::EMAIL);
        Mail::assertSentCount(1);

        $this->travel(EmailOtpService::RESEND_AFTER + 1)->seconds();

        $this->postJson(route('register.otp.send'))->assertOk()->assertJson(['email' => self::EMAIL]);
        Mail::assertSentCount(2);
    }

    public function test_only_the_latest_code_works_after_resend(): void
    {
        $this->sendCode();
        $first = $this->sentCode();

        $this->travel(EmailOtpService::RESEND_AFTER + 1)->seconds();
        $this->postJson(route('register.otp.send'))->assertOk();

        $codes = [];
        Mail::assertSent(LoginOtpMail::class, function ($mail) use (&$codes) {
            $codes[] = $mail->code;

            return true;
        });
        $latest = end($codes);

        if ($first !== $latest) {
            $this->postJson(route('register.otp.verify'), ['code' => $first])->assertStatus(422);
        }

        $this->postJson(route('register.otp.verify'), ['code' => $latest])->assertOk();
        $this->assertAuthenticated();
    }

    public function test_blocked_account_cannot_request_a_code(): void
    {
        User::factory()->create(['email' => self::EMAIL, 'is_blocked' => true]);

        $this->sendCode()->assertStatus(422)->assertJsonValidationErrors('email');
        Mail::assertNothingSent();
    }

    public function test_verify_returns_to_intended_page(): void
    {
        $this->get(route('checkout.index'))->assertRedirect(route('login'));

        $this->sendCode();
        $this->postJson(route('register.otp.verify'), ['code' => $this->sentCode()])
            ->assertJson(['redirect' => route('checkout.index')]);
    }

    public function test_change_email_clears_the_pending_code(): void
    {
        $this->sendCode();
        $code = $this->sentCode();

        $this->postJson(route('register.otp.reset'))->assertOk();

        $this->postJson(route('register.otp.verify'), ['code' => $code])->assertStatus(422);
        $this->get(route('register'))->assertSee('Send code');
    }

    public function test_login_page_links_to_email_code(): void
    {
        $this->get(route('login'))->assertSee('Email me a login code');
        $this->get(route('login.code'))->assertOk()->assertSee('Log in with your email');
    }

    public function test_email_named_user_gets_friendly_name_and_must_add_a_real_one(): void
    {
        $user = User::factory()->create(['email' => self::EMAIL, 'name' => self::EMAIL]);

        $this->assertFalse($user->hasRealName());
        $this->assertSame('new.customer', $user->displayName());

        $this->actingAs($user)->get(route('account.profile'))
            ->assertOk()
            ->assertSee('<h2>new.customer</h2>', false)
            ->assertDontSee('value="'.self::EMAIL.'" required autocomplete="name"', false);

        $user->update(['name' => 'Asha Rana']);
        $this->assertTrue($user->hasRealName());
        $this->assertSame('Asha Rana', $user->displayName());
    }
}
