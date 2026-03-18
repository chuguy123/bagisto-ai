<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Webkul\Checkout\Models\Cart;

class SendAbandonedCartReminder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly int $cartId
    ) {}

    public function handle(): void
    {
        $cart = Cart::with(['items.product', 'customer'])->find($this->cartId);

        if (! $cart || ! $cart->customer || ! $cart->customer->email) {
            return;
        }

        Mail::send(
            'emails.abandoned-cart',
            ['cart' => $cart, 'customer' => $cart->customer],
            fn ($message) => $message
                ->to($cart->customer->email, $cart->customer->name)
                ->subject('You left something behind — ' . config('app.name'))
        );
    }
}
