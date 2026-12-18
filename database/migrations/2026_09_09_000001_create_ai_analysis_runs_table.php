<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('status', 20)->default('pending');
            $table->json('scope')->nullable();

            $table->string('model', 60)->nullable();

            // Usage is recorded per run so spend is visible here rather than in
            // the provider's dashboard at the end of the month.
            $table->unsignedBigInteger('prompt_tokens')->default(0);
            $table->unsignedBigInteger('completion_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            $table->decimal('budget_usd', 10, 6)->nullable();

            $table->unsignedInteger('items_total')->default(0);
            $table->unsignedInteger('items_processed')->default(0);
            $table->unsignedInteger('items_from_cache')->default(0);

            // A partial run must look partial: these two say it stopped early
            // and why, instead of leaving a truncated result looking complete.
            $table->string('stop_reason', 30)->nullable();
            $table->text('error')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_analysis_runs');
    }
};
