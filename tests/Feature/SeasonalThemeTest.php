<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\RazorpayService;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Tests\TestCase;

class SeasonalThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // Keep the old Diwali ticker out of the way, whatever today's date is.
        config(['hillnest.sale_banner.enabled' => false]);
    }

    private function useTheme(string $key): void
    {
        config(['themes.active' => $key]);
        $this->app->forgetInstance(ThemeService::class);
    }

    private function product(): Product
    {
        return Product::create([
            'name' => 'Hill Nest Pure Bilona Ghee — 1kg',
            'slug' => 'hill-nest-pure-bilona-ghee-1kg',
            'description' => 'Pure A2 bilona ghee.',
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'is_featured' => true,
        ]);
    }

    public function test_the_migration_creates_the_christmas_coupon(): void
    {
        $coupon = Coupon::where('code', 'XMAS2026')->first();

        $this->assertNotNull($coupon);
        $this->assertTrue($coupon->for_all);
        $this->assertSame('percent', $coupon->type);
        $this->assertSame(15.0, (float) $coupon->value);
        $this->assertSame('15%', $coupon->value_label);
    }

    public function test_christmas_theme_shows_the_festive_ui_and_offer(): void
    {
        $this->useTheme('christmas');
        $this->travelTo('2026-12-24 12:00:00');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme="christmas"', false)
            ->assertSee('css/themes/base.css', false)
            ->assertSee('css/themes/christmas.css', false)
            ->assertSee('js/themes/christmas.js', false)
            ->assertSee('id="theme-offer"', false)
            ->assertSee('Special Christmas Savings on Pure A2 Bilona Ghee')
            ->assertSee('data-copy-coupon="XMAS2026"', false)
            ->assertSee('Extra 15% off with code XMAS2026')
            ->assertSee('valid till 31 Dec 2026')
            // The hero is left out; the banner headline is the page's only <h1>.
            ->assertDontSee('<section class="hero">', false)
            ->assertDontSee('homepage_image', false)
            ->assertSee('<h1 class="theme-promo__title"', false);

        // The banner is homepage-only; the ticker and colours run site-wide.
        $this->get(route('shop.index'))
            ->assertOk()
            ->assertSee('announcement--theme', false)
            ->assertDontSee('id="theme-offer"', false);
    }

    public function test_new_year_is_the_configured_theme_and_shows_its_offer(): void
    {
        // The fallback in config/themes.php, whatever SITE_THEME says on this machine.
        $this->assertStringContainsString("env('SITE_THEME', 'newyear')", file_get_contents(config_path('themes.php')));

        $this->useTheme('newyear');
        $this->travelTo('2027-01-01 10:00:00');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme="newyear"', false)
            ->assertSee('css/themes/newyear.css', false)
            ->assertSee('js/themes/newyear.js', false)
            ->assertSee('class="ny-art"', false)
            ->assertSee('Begin 2027 with Pure A2 Bilona Ghee')
            ->assertSee('data-copy-coupon="NEWYEAR2027"', false)
            ->assertSee('Extra 15% off with code NEWYEAR2027')
            ->assertSee('valid till 15 Jan 2027')
            ->assertDontSee('<section class="hero">', false)
            ->assertDontSee('Christmas')
            ->assertDontSee('XMAS2026');

        // After the last day the offer goes and the hero comes back.
        $this->travelTo('2027-01-16 10:00:00');
        $this->useTheme('newyear');

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('NEWYEAR2027')
            ->assertSee('<section class="hero">', false);
    }

    public function test_new_year_coupon_gives_15_percent_until_it_expires(): void
    {
        $this->travelTo('2027-01-15 12:00:00');
        $this->postJson(route('cart.add', $this->product()), ['quantity' => 2])->assertOk();

        $this->postJson(route('checkout.coupon.apply'), ['coupon_code' => 'newyear2027'])
            ->assertOk()
            ->assertJsonPath('coupon.code', 'NEWYEAR2027')
            ->assertJsonPath('summary.discount', 300);

        $this->travelTo('2027-01-16 10:00:00');
        $this->postJson(route('checkout.coupon.apply'), ['coupon_code' => 'NEWYEAR2027'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['coupon_code' => 'This coupon has expired.']);
    }

    public function test_default_theme_restores_the_original_ui(): void
    {
        $this->useTheme('default');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme="default"', false)
            ->assertDontSee('css/themes/', false)
            ->assertDontSee('js/themes/', false)
            ->assertDontSee('theme-offer', false)
            ->assertDontSee('announcement--theme', false)
            ->assertSee('Pure A2 Bilona Ghee from Upper Shimla')
            ->assertSee('<section class="hero">', false);
    }

    public function test_unknown_theme_falls_back_to_default(): void
    {
        $this->useTheme('does-not-exist');

        $this->assertSame('default', app(ThemeService::class)->key());
        $this->get(route('home'))->assertOk()->assertDontSee('css/themes/', false);
    }

    public function test_offer_is_not_advertised_once_the_coupon_expires(): void
    {
        $this->useTheme('christmas');
        $this->travelTo('2027-01-01 10:00:00');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme="christmas"', false)
            ->assertDontSee('id="theme-offer"', false)
            ->assertDontSee('XMAS2026')
            // With no banner to replace it, the hero comes back.
            ->assertSee('<section class="hero">', false);
    }

    public function test_coupon_flow_from_cart_to_paid_order(): void
    {
        $this->useTheme('christmas');
        $this->travelTo('2026-12-24 12:00:00');
        $product = $this->product();
        $user = User::factory()->create();

        config(['services.razorpay.secret' => 'test-secret']);
        $this->mock(RazorpayService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getKey')->andReturn('rzp_test_key');
            $mock->shouldReceive('createOrder')->andReturn(['id' => 'order_test_123']);
            $mock->shouldReceive('verifySignature')->andReturn(true);
        });

        // Guest adds two jars (₹2,000) and applies the code in lower case from the cart.
        $this->postJson(route('cart.add', $product), ['quantity' => 2])->assertOk();

        $this->postJson(route('checkout.coupon.apply'), ['coupon_code' => 'xmas2026'])
            ->assertOk()
            ->assertJsonPath('coupon.code', 'XMAS2026')
            ->assertJsonPath('summary.subtotal', 2000)
            ->assertJsonPath('summary.discount', 300);

        // Signs in and pays. The discount is worked out on the server, so a
        // tampered amount from the browser is simply not accepted as input.
        $this->actingAs($user);
        $response = $this->postJson(route('checkout.payment.create'), [
            'customer_name' => 'Asha Verma',
            'customer_email' => 'asha@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => 'Mall Road',
            'city' => 'Shimla',
            'state' => 'Himachal Pradesh',
            'pincode' => '171001',
            'coupon_code' => 'XMAS2026',
            'discount_amount' => 2000,
            'total' => 1,
        ])->assertOk();

        $order = Order::findOrFail($response->json('order_id'));
        $this->assertSame('XMAS2026', $order->coupon_code);
        $this->assertSame(2000.0, (float) $order->subtotal);
        $this->assertSame(300.0, (float) $order->discount_amount);
        $this->assertSame(round(1700 + (float) $order->shipping_fee, 2), (float) $order->total);
        $this->assertSame((int) round($order->total * 100), $response->json('amount'));

        $this->postJson(route('checkout.payment.verify'), [
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_test_123',
            'razorpay_payment_id' => 'pay_test_123',
            'razorpay_signature' => 'sig',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertTrue(Coupon::where('code', 'XMAS2026')->first()->isRedeemedByUser($user));

        // Once per customer: the same account can't use it again.
        $this->postJson(route('cart.add', $product))->assertOk();
        $this->postJson(route('checkout.coupon.apply'), ['coupon_code' => 'XMAS2026'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['coupon_code' => 'You have already used this coupon.']);
    }

    public function test_coupon_is_rejected_after_it_expires(): void
    {
        $this->travelTo('2027-01-01 10:00:00');
        $this->postJson(route('cart.add', $this->product()))->assertOk();

        $this->postJson(route('checkout.coupon.apply'), ['coupon_code' => 'XMAS2026'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['coupon_code' => 'This coupon has expired.']);
    }
}
