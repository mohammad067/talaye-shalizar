<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['user_id', 'placed_at', 'id'], 'orders_customer_history_index');
            $table->index('placed_at');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->index(['status', 'deleted_at', 'product_id', 'price_rials'], 'variants_active_price_index');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['status', 'paid_at']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->index('created_at');
        });

        Schema::table('analytics_events', function (Blueprint $table): void {
            $table->index(['event_type', 'event_date', 'analytics_session_id'], 'events_type_date_session_index');
            $table->index('occurred_at');
            // InnoDB creates the foreign key index automatically. SQLite does not.
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->index('analytics_session_id');
            }
        });

        Schema::table('analytics_sessions', function (Blueprint $table): void {
            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('analytics_sessions', function (Blueprint $table): void {
            $table->dropIndex(['last_seen_at']);
        });

        Schema::table('analytics_events', function (Blueprint $table): void {
            $table->dropIndex('events_type_date_session_index');
            $table->dropIndex(['occurred_at']);
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropIndex(['analytics_session_id']);
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['status', 'paid_at']);
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropIndex('variants_active_price_index');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_customer_history_index');
            $table->dropIndex(['placed_at']);
        });
    }
};
