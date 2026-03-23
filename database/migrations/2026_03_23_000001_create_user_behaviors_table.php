<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_behaviors', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('product_id')->nullable();
            $table->string('event_type', 30);
            $table->decimal('weight', 3, 1)->default(1.0);
            $table->json('metadata')->nullable();
            $table->unsignedInteger('channel_id')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'product_id']);
            $table->index('event_type');
            $table->index('created_at');

            $table->foreign('customer_id')
                ->references('id')
                ->on('customers')
                ->cascadeOnDelete();

            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_behaviors');
    }
};
