<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** F9 document side (revision 4 §4.9, C1): seller profiles, gapless series and immutable receipts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_seller_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name', 160);
            $table->text('address');
            $table->char('country', 2);
            $table->string('tax_id', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('receipt_prefix', 12);
            $table->timestamp('active_from'); // versioned: the newest profile active at the issue time applies
            $table->timestamps();
            $table->index('active_from', 'commerce_seller_active_idx');
        });

        Schema::create('commerce_document_series', function (Blueprint $table) {
            $table->id();
            $table->string('series', 24)->unique('commerce_doc_series_uq');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('commerce_invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('kind', 10); // receipt (legal invoices after C1)
            $table->string('series', 24);
            $table->unsignedBigInteger('number');
            $table->foreignId('order_id')->nullable()->index('commerce_invoices_order_idx')->constrained('commerce_orders')->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->index('commerce_invoices_sub_idx')->constrained('commerce_subscriptions')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->index('commerce_invoices_user_idx')->constrained('users')->nullOnDelete();
            $table->string('source_ref', 190); // order:<ulid> or period:<subscription>:<start>; one document per source
            $table->foreignId('seller_profile_id')->index('commerce_invoices_seller_idx')->constrained('commerce_seller_profiles')->restrictOnDelete();
            $table->json('seller'); // copy of the seller profile at issue time
            $table->text('buyer_snapshot'); // encrypted
            $table->json('lines_snapshot');
            $table->char('currency', 3);
            $table->bigInteger('net_minor');
            $table->bigInteger('tax_minor')->nullable();
            $table->bigInteger('gross_minor');
            $table->string('tax_treatment', 12);
            $table->string('status', 10)->default('issued');
            $table->timestamp('issued_at');
            $table->date('retention_until');
            $table->boolean('legal_hold')->default(false);
            $table->timestamps();
            $table->unique(['series', 'number'], 'commerce_invoices_number_uq');
            $table->unique(['kind', 'source_ref'], 'commerce_invoices_source_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_invoices');
        Schema::dropIfExists('commerce_document_series');
        Schema::dropIfExists('commerce_seller_profiles');
    }
};
