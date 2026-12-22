<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 40);
            $table->decimal('monthly_price', 18, 2);
            $table->unsignedTinyInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 40);
            // Null means unlimited. 0 and 1 are off and on for switches.
            $table->unsignedInteger('limit')->nullable();
            $table->unique(['plan_id', 'feature']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->foreignId('next_plan_id')->nullable()->constrained('plans');
            $table->timestamp('next_starts_at')->nullable();
            $table->boolean('is_trial')->default(false);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->index();
            $table->timestamps();
        });

        Schema::create('usage_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 40);
            $table->string('period', 7);
            $table->unsignedInteger('used')->default(0);
            $table->unique(['company_id', 'feature', 'period']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->unsignedTinyInteger('percent_off');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('plan_id')->constrained();
            $table->foreignId('coupon_id')->nullable()->constrained();
            $table->unsignedTinyInteger('months');
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('BDT');
            $table->string('gateway', 20);
            $table->string('merchant_transaction_id', 60)->unique();
            $table->string('gateway_transaction_id', 100)->nullable();
            // pending, paid, failed, cancelled, refunded
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->string('kind', 30);
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('payment_id')->unique()->constrained();
            $table->string('number', 30)->unique();
            $table->json('lines');
            $table->decimal('subtotal', 18, 2);
            $table->decimal('vat', 18, 2)->default(0);
            $table->decimal('total', 18, 2);
            $table->timestamp('issued_at');
            $table->timestamps();
        });

        Schema::create('license_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('external_id')->nullable();
            $table->timestamp('synced_until')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('last_error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('company_id')->nullable();
            $table->string('event', 60)->index();
            $table->json('data')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('content_pages', function (Blueprint $table) {
            $table->string('slug', 40)->primary();
            $table->string('title');
            $table->longText('body');
            $table->timestamps();
        });
    }
};
