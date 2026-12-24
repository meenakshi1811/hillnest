<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderNotificationService;
use App\Services\OrderPaymentService;
use App\Services\RazorpayService;
use Illuminate\Console\Command;

/** Finds orders the customer paid for on Razorpay that this site still shows as unpaid. */
class ReconcilePayments extends Command
{
    protected $signature = 'orders:reconcile-payments
        {--days=90 : How many days back to look}
        {--fix : Mark the orders found as paid and send their confirmation emails}';

    protected $description = 'Compare unpaid orders with Razorpay and list (or fix) the ones that were really paid';

    public function handle(RazorpayService $razorpay, OrderPaymentService $payments, OrderNotificationService $notifications): int
    {
        $found = 0;
        $errors = 0;

        $orders = Order::query()
            ->whereNotIn('payment_status', ['paid', 'refunded'])
            ->whereNotNull('razorpay_order_id')
            ->where('created_at', '>=', now()->subDays((int) $this->option('days')))
            ->lazyById();

        foreach ($orders as $order) {
            try {
                $paymentId = $razorpay->capturedPaymentId($order->razorpay_order_id);
            } catch (\Throwable $e) {
                $errors++;
                $this->error("{$order->order_number}: could not check with Razorpay ({$e->getMessage()})");

                continue;
            }

            if (! $paymentId) {
                continue;
            }

            $found++;
            $this->line("{$order->order_number}  ₹{$order->total}  {$order->created_at->format('d M Y')}  {$paymentId}");

            if ($this->option('fix')) {
                $payments->confirm($order, $paymentId);
                $notifications->sendOrderConfirmationEmails($order);
            }
        }

        $this->info($found === 0
            ? 'No paid orders are missing.'
            : "{$found} paid order(s) ".($this->option('fix') ? 'fixed.' : 'were shown as unpaid. Run again with --fix to mark them paid.'));

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
