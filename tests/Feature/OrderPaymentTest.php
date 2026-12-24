<?php

namespace Tests\Feature;

use App\Mail\NewOrderAdminMail;
use App\Mail\OrderThankYouMail;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderPaymentService;
use App\Services\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

class OrderPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake();
        config(['hillnest.order_notification_emails' => ['shop@example.com'], 'services.razorpay.secret' => 'secret']);

        $this->mock(RazorpayService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getKey')->andReturn('rzp_test');
            $mock->shouldReceive('createOrder')->andReturn(['id' => 'order_new']);
            $mock->shouldReceive('verifySignature', 'verifyWebhookSignature')->andReturn(true);
            $mock->shouldReceive('capturedPaymentId')->andReturnUsing(fn ($id) => $id === 'order_paid' ? 'pay_found' : null);
        });

        $this->user = User::factory()->create();
        $this->product = Product::create([
            'name' => 'Ghee 1kg', 'slug' => 'ghee-1kg', 'description' => 'Ghee.',
            'price' => 1000, 'stock' => 5, 'is_active' => true,
        ]);
    }

    private function order(string $razorpayId, int $quantity = 1, array $extra = []): Order
    {
        $order = Order::create($extra + [
            'order_number' => 'HN-'.$razorpayId, 'user_id' => $this->user->id,
            'customer_name' => 'Asha', 'customer_email' => 'asha@example.com', 'customer_phone' => '9876543210',
            'shipping_address' => 'Mall Road', 'city' => 'Shimla', 'state' => 'HP', 'pincode' => '171001',
            'subtotal' => 1000, 'shipping_fee' => 0, 'discount_amount' => 0, 'total' => 1000,
            'payment_method' => 'razorpay', 'payment_status' => 'pending', 'razorpay_order_id' => $razorpayId, 'status' => 'pending',
        ]);
        $order->items()->create([
            'product_id' => $this->product->id, 'product_name' => 'Ghee 1kg',
            'unit_price' => 1000, 'quantity' => $quantity, 'line_total' => 1000 * $quantity,
        ]);

        return $order;
    }

    private function webhook(string $razorpayId): TestResponse
    {
        return $this->postJson(route('webhooks.razorpay'), [
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => $razorpayId]]],
        ]);
    }

    private function verify(Order $order): TestResponse
    {
        return $this->actingAs($this->user)->postJson(route('checkout.payment.verify'), [
            'order_id' => $order->id, 'razorpay_order_id' => $order->razorpay_order_id,
            'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'sig',
        ]);
    }

    public function test_browser_and_webhook_together_count_the_order_once(): void
    {
        $order = $this->order('order_a', 2);

        $this->verify($order)->assertOk();
        $this->webhook('order_a')->assertOk();
        $this->webhook('order_a')->assertOk();

        $this->assertTrue($order->fresh()->isPaid());
        $this->assertSame(3, $this->product->fresh()->stock);
        Mail::assertSent(OrderThankYouMail::class, 1);
        Mail::assertSent(NewOrderAdminMail::class, 1);
    }

    public function test_emails_are_sent_without_the_webhook(): void
    {
        $this->verify($this->order('order_a'))->assertOk();

        Mail::assertSent(OrderThankYouMail::class, 1);
        Mail::assertSent(NewOrderAdminMail::class, 1);
    }

    public function test_paid_order_is_kept_when_stock_ran_out(): void
    {
        $this->product->update(['stock' => 1]);
        $order = $this->order('order_a', 2);

        $this->webhook('order_a')->assertOk();

        $this->assertTrue($order->fresh()->isPaid());
        $this->assertStringContainsString('Not enough stock', $order->fresh()->payment_error);
        $this->assertSame(0, $this->product->fresh()->stock);
    }

    public function test_two_orders_paid_with_the_same_coupon_are_both_kept(): void
    {
        $shared = Coupon::where('code', 'XMAS2026')->firstOrFail();
        $personal = Coupon::create(['code' => 'ONE', 'user_id' => $this->user->id, 'type' => 'fixed', 'value' => 50]);

        foreach ([$shared, $personal] as $coupon) {
            $use = ['coupon_id' => $coupon->id, 'coupon_code' => $coupon->code];
            $first = $this->order('order_1'.$coupon->id, 1, $use);
            $second = $this->order('order_2'.$coupon->id, 1, $use);

            $this->webhook($first->razorpay_order_id)->assertOk();
            $this->webhook($second->razorpay_order_id)->assertOk();

            $this->assertTrue($first->fresh()->isPaid());
            $this->assertNull($first->fresh()->payment_error);
            $this->assertTrue($second->fresh()->isPaid());
            $this->assertStringContainsString('already used', $second->fresh()->payment_error);
        }
    }

    public function test_refunded_and_cancelled_orders_are_not_reopened_by_a_late_webhook(): void
    {
        $refunded = $this->order('order_a', 1, ['payment_status' => 'refunded']);
        $cancelled = $this->order('order_b', 1, ['status' => 'cancelled']);

        $this->webhook('order_a')->assertOk();
        $this->webhook('order_b')->assertOk();

        $this->assertSame('refunded', $refunded->fresh()->payment_status);
        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->assertTrue($cancelled->fresh()->isPaid());
    }

    public function test_webhook_asks_razorpay_to_retry_when_saving_fails(): void
    {
        $this->order('order_a');
        $this->mock(OrderPaymentService::class)->shouldReceive('confirm')->andThrow(new \RuntimeException('db down'));

        $this->webhook('order_a')->assertStatus(500);
    }

    public function test_reconcile_lists_first_and_fixes_only_when_asked(): void
    {
        $paid = $this->order('order_paid');
        $unpaid = $this->order('order_unpaid');

        $this->artisan('orders:reconcile-payments')->expectsOutputToContain($paid->order_number)->assertSuccessful();
        $this->assertFalse($paid->fresh()->isPaid());

        $this->artisan('orders:reconcile-payments --fix')->assertSuccessful();
        $this->assertTrue($paid->fresh()->isPaid());
        $this->assertFalse($unpaid->fresh()->isPaid());
    }

    public function test_checkout_checks_phone_and_pincode(): void
    {
        $this->actingAs($this->user)->postJson(route('cart.add', $this->product))->assertOk();
        $data = [
            'customer_name' => 'Asha', 'customer_email' => 'asha@example.com', 'shipping_address' => 'Mall Road',
            'city' => 'Shimla', 'state' => 'HP',
        ];

        $this->postJson(route('checkout.payment.create'), $data + ['customer_phone' => '12345', 'pincode' => '17100'])
            ->assertStatus(422)->assertJsonValidationErrors(['customer_phone', 'pincode']);

        $id = $this->postJson(route('checkout.payment.create'), $data + ['customer_phone' => '+91 98765-43210', 'pincode' => '171 001'])
            ->assertOk()->json('order_id');

        $this->assertSame('9876543210', Order::find($id)->customer_phone);
        $this->assertSame('171001', Order::find($id)->pincode);
    }
}
