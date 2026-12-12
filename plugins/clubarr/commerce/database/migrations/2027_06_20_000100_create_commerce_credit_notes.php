<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** F9 credit notes (revision 4 §4.9): one per refund or correction, against an issued receipt; immutable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('series', 24);
            $table->unsignedBigInteger('number');
            $table->foreignId('invoice_id')->index('commerce_credit_notes_invoice_idx')->constrained('commerce_invoices')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->index('commerce_credit_notes_user_idx')->constrained('users')->nullOnDelete();
            $table->string('refund_ref', 190); // the ledger refund (or correction) it documents; one note per reference
            $table->string('reason', 200);
            $table->json('seller');
            $table->text('buyer_snapshot'); // encrypted
            $table->char('currency', 3);
            $table->bigInteger('net_minor');
            $table->bigInteger('tax_minor')->nullable();
            $table->bigInteger('gross_minor');
            $table->timestamp('issued_at');
            $table->date('retention_until');
            $table->boolean('legal_hold')->default(false);
            $table->timestamps();
            $table->unique(['series', 'number'], 'commerce_credit_notes_number_uq');
            $table->unique(['invoice_id', 'refund_ref'], 'commerce_credit_notes_refund_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_credit_notes');
    }
};
