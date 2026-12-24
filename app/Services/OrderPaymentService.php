<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The one place an order becomes "paid". The browser (after checkout) and the
 * Razorpay webhook often report the same payment at the same moment, so the
 * order row is locked and only the first caller changes stock and coupons.
 *
 * The customer's money is already taken by the time this runs. A stock or
 * coupon problem is therefore noted for the admin, never a reason to fail.
 */
class OrderPaymentService
{
    public function __construct(private CouponService $coupons) {}

    /** @return bool True when this call marked the order paid; false when it was already settled. */
    public function confirm(Order $order, string $razorpayPaymentId): bool
    {
        $confirmed = DB::transaction(function () use ($order, $razorpayPaymentId) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (in_array($locked->payment_status, ['paid', 'refunded'], true)) {
                return false;
            }

            $issues = $this->takeStock($locked);

            if ($locked->coupon_id && $locked->coupon && ! $this->coupons->markUsed($locked->coupon, $locked)) {
                $issues[] = "Coupon {$locked->coupon_code} was already used on another order.";
            }

            if ($locked->status === 'cancelled') {
                $issues[] = 'Payment arrived after the order was cancelled. Refund it or reopen the order.';
            }

            $locked->update([
                'payment_status' => 'paid',
                'razorpay_payment_id' => $razorpayPaymentId,
                'paid_at' => now(),
                'status' => $locked->status === 'cancelled' ? 'cancelled' : 'confirmed',
                'payment_error' => $issues === [] ? null : 'Paid, but needs a check: '.implode(' ', $issues),
            ]);

            if ($issues !== []) {
                Log::warning('Paid order needs a check', ['order_id' => $locked->id, 'issues' => $issues]);
            }

            return true;
        }, 3);

        $order->refresh();

        return $confirmed;
    }

    /** @return list<string> */
    private function takeStock(Order $order): array
    {
        $issues = [];

        // Always lock products in the same order, so two payments can't block each other.
        foreach ($order->items()->orderBy('product_id')->get() as $item) {
            $product = $item->product_id ? Product::query()->lockForUpdate()->find($item->product_id) : null;

            if (! $product) {
                continue;
            }

            $available = max(0, (int) $product->stock);

            if ($available < $item->quantity) {
                $issues[] = "Not enough stock for {$item->product_name}: {$item->quantity} ordered, {$available} left.";
            }

            $product->update(['stock' => $available - min($available, $item->quantity)]);
        }

        return $issues;
    }
}
