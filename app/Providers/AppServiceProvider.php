<?php

namespace App\Providers;

use App\Kafka\KafkaProducer;
use App\Listeners\OrderPlacedListener;
use App\Listeners\PublishProductUpdated;
use App\Listeners\RecordCartAddBehavior;
use App\Listeners\RecordPurchaseBehavior;
use App\Listeners\RecordWishlistBehavior;
use App\Services\Ai\OpenAiAnalyst;
use App\Services\Contracts\AiAnalystInterface;
use App\Services\Contracts\TelegramServiceInterface;
use App\Services\TelegramService;
use Barryvdh\Debugbar\Facades\Debugbar;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $allowedIPs = array_map('trim', explode(',', config('app.debug_allowed_ips')));

        $allowedIPs = array_filter($allowedIPs);

        if (empty($allowedIPs)) {
            return;
        }

        if (in_array(Request::ip(), $allowedIPs)) {
            Debugbar::enable();
        } else {
            Debugbar::disable();
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ParallelTesting::setUpTestDatabase(function (string $database, int $token) {
            Artisan::call('db:seed');
        });

        // Bagisto fires string-based events — listen to new order placement
        Event::listen('checkout.order.save.after', OrderPlacedListener::class);

        // Behavior tracking for AI recommendations (Task 5)
        Event::listen('checkout.order.save.after', RecordPurchaseBehavior::class);
        Event::listen('customer.wishlist.create.after', RecordWishlistBehavior::class);
        Event::listen('checkout.cart.add.after', RecordCartAddBehavior::class);

        // Product copy changed -> Kafka -> queued re-grade. The job checks the
        // content hash, so an edit that left the text alone costs nothing.
        Event::listen('catalog.product.update.after', PublishProductUpdated::class);

        $this->app->singleton(TelegramServiceInterface::class, TelegramService::class);
        $this->app->singleton(AiAnalystInterface::class, OpenAiAnalyst::class);
        $this->app->singleton(KafkaProducer::class);
    }
}
