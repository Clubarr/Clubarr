<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->index()->constrained('commerce_payments')->restrictOnDelete();
            $table->foreignId('invoice_id')->index()->constrained('commerce_invoices')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 64)->unique();
            $table->string('provider_refund_ref', 190)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 32);
            $table->string('reason', 200);
            $table->string('initiated_by', 16);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['payment_id', 'provider_refund_ref'], 'commerce_refunds_provider_uq');
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_refunds');
    }
};
