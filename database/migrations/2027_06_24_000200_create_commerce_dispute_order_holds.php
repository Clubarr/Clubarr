<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_dispute_order_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('commerce_orders')->restrictOnDelete();
            $table->string('prior_status', 32);
            $table->string('state', 16)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_dispute_order_holds');
    }
};
