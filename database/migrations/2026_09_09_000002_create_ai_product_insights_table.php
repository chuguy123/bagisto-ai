<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_product_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('ai_analysis_runs')->cascadeOnDelete();
            $table->unsignedInteger('product_id');

            // sha256 of the copy that was analysed. The unique index below turns
            // "don't pay twice for unchanged text" into a property of the schema
            // instead of a convention the calling code has to remember.
            $table->char('content_hash', 64);

            $table->json('scores');
            $table->json('issues')->nullable();
            $table->text('suggestion')->nullable();

            $table->string('model', 60);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);

            $table->timestamps();

            $table->unique(['product_id', 'content_hash']);
            $table->index('run_id');

            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_product_insights');
    }
};
