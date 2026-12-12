<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('commerce_orders')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('document', 20);
            $table->char('version_hash', 64);
            $table->json('document_snapshot');
            $table->timestamp('accepted_at');
            $table->char('ip_hash', 64)->nullable();
            $table->unique(['order_id', 'document'], 'commerce_consents_order_doc_uq');
        });

        Schema::create('commerce_trial_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('product_line_id')->index()->constrained('commerce_product_lines')->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained('commerce_orders')->restrictOnDelete();
            $table->timestamp('redeemed_at');
            $table->unique(['user_id', 'product_line_id'], 'commerce_trial_member_line_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_trial_redemptions');
        Schema::dropIfExists('commerce_consents');
    }
};
