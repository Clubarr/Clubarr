<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('pending');
            $table->string('payment_source', 10);
            $table->text('billing_snapshot');
            $table->json('tax_snapshot');
            $table->json('snapshot');
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->nullable();
            $table->unsignedBigInteger('total_minor');
            $table->foreignId('gateway_account_id')->nullable()->index()->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->string('checkout_ref', 190)->nullable();
            $table->string('idempotency_key', 190)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->boolean('legal_hold')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'created_at'], 'commerce_orders_buyer_created_idx');
            $table->index(['status', 'updated_at'], 'commerce_orders_status_updated_idx');
        });

        Schema::create('commerce_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained('commerce_orders')->restrictOnDelete();
            $table->foreignId('product_id')->index()->constrained('commerce_products')->restrictOnDelete();
            $table->foreignId('price_id')->index()->constrained('commerce_prices')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_minor');
            $table->string('kind', 20);
            $table->text('recipient_email')->nullable();
            $table->foreignId('recipient_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('fulfilment_status', 32)->default('pending');
            $table->text('fulfilment_error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_order_items');
        Schema::dropIfExists('commerce_orders');
    }
};
