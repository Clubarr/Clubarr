<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_capacity', function (Blueprint $table) {
            $table->foreignId('product_id')->primary()->constrained('commerce_products')->restrictOnDelete();
            $table->unsignedInteger('capacity');
            $table->unsignedInteger('used')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->timestamps();
        });

        Schema::create('commerce_capacity_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->unique('commerce_capacity_item_uq')->constrained('commerce_order_items')->restrictOnDelete();
            $table->foreignId('product_id')->index('commerce_capacity_product_idx')->constrained('commerce_capacity', 'product_id')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 12);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at'], 'commerce_capacity_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_capacity_reservations');
        Schema::dropIfExists('commerce_capacity');
    }
};
