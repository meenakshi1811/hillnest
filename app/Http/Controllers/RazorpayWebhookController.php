<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\MetaConversionsService;
use App\Services\OrderNotificationService;
use App\Services\OrderPaymentService;
use App\Services\RazorpayService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class RazorpayWebhookController extends Controller
{
    public function __construct(
        protected RazorpayService $razorpay,
        protected OrderPaymentService $payments,
        protected OrderNotificationService $orderNotifications,
        protected MetaConversionsService $meta,
    ) {}

    public function handle(Request $request): Response
    {
        $signature = $request->header('X-Razorpay-Signature', '');

        if (! $this->razorpay->verifyWebhookSignature($request->getContent(), $signature)) {
            return response('Invalid signature', 400);
        }

        $payload = $request->json()->all();
        $event = $payload['event'] ?? null;

        if ($event === 'payment.captured') {
            try {
                $this->handlePaymentCaptured($payload);
            } catch (\Throwable $e) {
                Log::error('Razorpay webhook payment.captured failed', ['message' => $e->getMessage()]);

                // Anything but a 2xx makes Razorpay send the event again later.
                return response('Temporary error', 500);
            }
        }

        if ($event === 'payment.failed') {
            $this->handlePaymentFailed($payload);
        }

        return response('OK', 200);
    }

    /** @param array<string, mixed> $payload */
    protected function handlePaymentCaptured(array $payload): void
    {
        $payment = $payload['payload']['payment']['entity'] ?? null;

        if (! is_array($payment)) {
            return;
        }

        $razorpayOrderId = $payment['order_id'] ?? null;
        $razorpayPaymentId = $payment['id'] ?? null;

        if (! $razorpayOrderId || ! $razorpayPaymentId) {
            return;
        }

        $order = Order::query()
            ->where('razorpay_order_id', $razorpayOrderId)
            ->first();

        if (! $order) {
            return;
        }

        $this->payments->confirm($order, $razorpayPaymentId);

        // The payment is saved; a problem from here on must not make Razorpay retry it.
        rescue(fn () => $this->meta->sendPurchase($order->fresh(), false));
        rescue(fn () => $this->orderNotifications->sendOrderConfirmationEmails($order));
    }

    /** @param array<string, mixed> $payload */
    protected function handlePaymentFailed(array $payload): void
    {
        $payment = $payload['payload']['payment']['entity'] ?? null;

        if (! is_array($payment)) {
            return;
        }

        $razorpayOrderId = $payment['order_id'] ?? null;

        if (! $razorpayOrderId) {
            return;
        }

        $order = Order::query()
            ->where('razorpay_order_id', $razorpayOrderId)
            ->first();

        if (! $order || $order->isPaid()) {
            return;
        }

        $order->update([
            'payment_status' => 'failed',
            'payment_error' => $payment['error_description'] ?? 'Payment failed.',
        ]);
    }
}
