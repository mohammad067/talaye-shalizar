<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_sessions', function (Blueprint $table): void {
            $table->id();
            $table->char('session_hash', 64)->unique();
            $table->char('visitor_hash', 64);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('landing_path', 500);
            $table->string('referrer_host')->nullable();
            $table->string('traffic_channel', 30)->default('direct');
            $table->string('traffic_source', 100)->nullable();
            $table->string('device_type', 20);
            $table->string('browser', 40);
            $table->string('operating_system', 40);
            $table->boolean('is_bot')->default(false);
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->index(['visitor_hash', 'started_at']);
            $table->index(['traffic_channel', 'started_at']);
            $table->index(['device_type', 'started_at']);
            $table->index(['is_bot', 'started_at']);
        });

        Schema::create('analytics_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('analytics_session_id')->constrained('analytics_sessions')->cascadeOnDelete();
            $table->char('event_hash', 64)->unique();
            $table->string('event_type', 40);
            $table->string('page_path', 500);
            $table->string('subject_type', 30)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('search_query', 150)->nullable();
            $table->unsignedInteger('result_count')->nullable();
            $table->string('element_label', 200)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->date('event_date');
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['event_type', 'occurred_at']);
            $table->index(['event_date', 'event_type']);
            $table->index(['page_path', 'occurred_at']);
            $table->index(['search_query', 'occurred_at']);
            $table->index(['subject_type', 'subject_id', 'occurred_at']);
        });

        Schema::create('analytics_daily_summaries', function (Blueprint $table): void {
            $table->date('summary_date')->primary();
            $table->unsignedBigInteger('page_views')->default(0);
            $table->unsignedBigInteger('unique_visitors')->default(0);
            $table->unsignedBigInteger('human_views')->default(0);
            $table->unsignedBigInteger('bot_views')->default(0);
            $table->unsignedBigInteger('searches')->default(0);
            $table->unsignedBigInteger('zero_result_searches')->default(0);
            $table->unsignedBigInteger('javascript_errors')->default(0);
            $table->unsignedBigInteger('rage_clicks')->default(0);
            $table->unsignedBigInteger('not_found_views')->default(0);
            $table->unsignedBigInteger('cart_additions')->default(0);
            $table->unsignedBigInteger('checkout_starts')->default(0);
            $table->unsignedBigInteger('orders_created')->default(0);
            $table->json('sources')->nullable();
            $table->json('devices')->nullable();
            $table->json('top_pages')->nullable();
            $table->timestamp('calculated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_summaries');
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('analytics_sessions');
    }
};
