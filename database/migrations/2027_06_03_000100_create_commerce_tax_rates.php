<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_tax_rates', function (Blueprint $table) {
            $table->id();
            $table->char('country', 2);
            $table->unsignedInteger('rate_bp');
            $table->string('label', 100);
            $table->date('active_from');
            $table->date('active_to')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['country', 'active_from', 'active_to'], 'commerce_tax_rates_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_tax_rates');
    }
};
