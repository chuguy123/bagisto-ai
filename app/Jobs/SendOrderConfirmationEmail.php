<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Webkul\Sales\Models\Order;

class SendOrderConfirmationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $orderId
    ) {}

    public function handle(): void
    {
        $order = Order::with(['items', 'customer', 'billing_address'])->find($this->orderId);

        if (! $order || ! $order->customer_email) {
            return;
        }

        Mail::send(
            'emails.order-confirmation',
            ['order' => $order],
            fn ($message) => $message
                ->to($order->customer_email, $order->customer_full_name)
                ->subject("Order #{$order->increment_id} confirmed — " . config('app.name'))
        );
    }
}
