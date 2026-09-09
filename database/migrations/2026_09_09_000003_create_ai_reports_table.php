<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('ai_analysis_runs')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title');

            // The human-readable report, plus the numbers it was built from so
            // the dashboard (Task 8) can chart them without re-querying.
            $table->longText('body_markdown');
            $table->json('data')->nullable();

            $table->timestamps();

            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_reports');
    }
};
