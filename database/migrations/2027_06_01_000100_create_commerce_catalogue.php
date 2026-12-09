<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commerce catalogue (architecture revision 4, §4.1 and R1). Additive; archived rows are never deleted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_product_lines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedInteger('sort')->default(0);
            $table->string('change_policy', 20)->default('at_renewal');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('commerce_products', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('product_line_id')->nullable()->index()->constrained('commerce_product_lines')->restrictOnDelete();
            $table->unsignedInteger('rank')->default(0);
            $table->string('kind', 20);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->string('visible', 10)->default('members');
            $table->unsignedInteger('sort')->default(0);
            $table->foreignId('invitation_template_id')->nullable()->index()->constrained('invitations')->restrictOnDelete();
            $table->unsignedInteger('credits')->nullable();
            $table->json('eligibility')->nullable();
            $table->json('refund_policy')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['active', 'visible', 'sort']);
        });

        Schema::create('commerce_prices', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('product_id')->constrained('commerce_products')->restrictOnDelete();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('tax_mode', 10);
            $table->string('interval', 5)->nullable();
            $table->unsignedSmallInteger('interval_count')->default(1);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('access_days')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['product_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_prices');
        Schema::dropIfExists('commerce_products');
        Schema::dropIfExists('commerce_product_lines');
    }
};
