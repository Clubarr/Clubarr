<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Payment gateway foundation (revision 4: §4.1 accounts, §4.15 currencies, §4.2 webhook inbox, §4.11 outbox). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_gateway_accounts', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('gateway', 10);
            $table->string('environment', 10);
            $table->boolean('enabled')->default(true);
            $table->string('label', 100);
            $table->text('credentials')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->string('merchant_ref', 190)->nullable();
            $table->string('api_version', 40)->nullable();
            $table->timestamp('last_test_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['gateway', 'environment']);
        });

        Schema::create('commerce_gateway_currencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gateway_account_id')->constrained('commerce_gateway_accounts')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->unsignedTinyInteger('exponent');
            $table->unsignedBigInteger('min_amount_minor')->default(1);
            $table->boolean('one_time')->default(true);
            $table->boolean('subscriptions')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->string('source', 20)->default('documentation');
            $table->timestamps();
            $table->unique(['gateway_account_id', 'currency'], 'commerce_gateway_currency_uq');
        });

        Schema::create('commerce_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gateway_account_id')->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->string('provider_event_id', 190);
            $table->string('type', 100);
            $table->text('payload');
            $table->boolean('signature_ok')->default(true);
            $table->string('status', 12)->default('received');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->unique(['gateway_account_id', 'provider_event_id'], 'commerce_webhook_account_event_uq');
            $table->index(['status', 'received_at']);
        });

        Schema::create('commerce_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 60);
            $table->string('key', 190)->unique();
            $table->json('payload');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('status', 10)->default('pending');
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_outbox');
        Schema::dropIfExists('commerce_webhook_events');
        Schema::dropIfExists('commerce_gateway_currencies');
        Schema::dropIfExists('commerce_gateway_accounts');
    }
};
