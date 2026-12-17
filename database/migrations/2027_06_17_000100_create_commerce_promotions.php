<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** F6 Promotion Engine (revision 4 §4.6, O4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_promotions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 120);
            $table->string('kind', 10); // percent|fixed
            $table->unsignedInteger('value'); // percent 1..100, or minor units for fixed
            $table->char('currency', 3)->nullable(); // fixed only; never applies to another currency
            $table->json('applies_to')->nullable(); // product ids; null = every product
            $table->string('audience', 20)->default('all'); // all|new_customers
            $table->boolean('first_period_only')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redeemed_count')->default(0); // reserved + redeemed
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('commerce_promotion_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->index('commerce_promo_codes_promo_idx')->constrained('commerce_promotions')->restrictOnDelete();
            $table->string('code', 40)->unique('commerce_promo_codes_code_uq'); // stored upper-case: case-insensitive
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('commerce_promotion_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->index('commerce_promo_red_promo_idx')->constrained('commerce_promotions')->restrictOnDelete();
            $table->foreignId('code_id')->index('commerce_promo_red_code_idx')->constrained('commerce_promotion_codes')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->index('commerce_promo_red_user_idx')->constrained('users')->nullOnDelete();
            $table->foreignId('order_id')->unique('commerce_promo_red_order_uq')->constrained('commerce_orders')->restrictOnDelete();
            $table->json('snapshot');
            $table->string('status', 10)->default('reserved'); // reserved|redeemed|released
            $table->timestamps();
            $table->index(['promotion_id', 'user_id', 'status'], 'commerce_promo_red_member_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_promotion_redemptions');
        Schema::dropIfExists('commerce_promotion_codes');
        Schema::dropIfExists('commerce_promotions');
    }
};
