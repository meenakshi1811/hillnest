<?php

namespace App\Services;

use App\Mail\NewOrderAdminMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Mail\OrderThankYouMail;
use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OrderNotificationService
{
    /**
     * Safe to call from both checkout and the webhook: each email goes out once.
     * A failed email is logged and can be sent by the next call; it never throws.
     */
    public function sendOrderConfirmationEmails(Order $order): void
    {
        $order->refresh()->load('items');

        if (! $order->isPaid()) {
            return;
        }

        $this->sendOnce($order, $this->cacheKey($order), $order->customer_email, new OrderThankYouMail($order));

        foreach ($this->adminRecipients() as $email) {
            $this->sendOnce($order, $this->cacheKey($order).':'.md5($email), $email, new NewOrderAdminMail($order));
        }
    }

    private function sendOnce(Order $order, string $key, string $to, Mailable $mail): void
    {
        if (! Cache::add($key, true, now()->addDays(30))) {
            return;
        }

        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $e) {
            Cache::forget($key);

            Log::error('Order confirmation email failed', [
                'order_id' => $order->id,
                'mail' => $mail::class,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function sendStatusUpdateEmail(Order $order, string $previousStatus): void
    {
        $order->loadMissing('items');

        Mail::to($order->customer_email)->send(new OrderStatusUpdatedMail($order, $previousStatus));
    }

    /** @return list<string> */
    private function adminRecipients(): array
    {
        return config('hillnest.order_notification_emails', []);
    }

    private function cacheKey(Order $order): string
    {
        return 'order-confirmation-emails:'.$order->id;
    }
}
