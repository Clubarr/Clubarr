<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Store presentation for products: a picture from Website → Pictures, a browsing category and a featured flag. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_products', function (Blueprint $table) {
            $table->string('image_key', 24)->nullable();
            $table->string('category', 60)->nullable();
            $table->boolean('featured')->default(false);
            $table->index(['featured', 'sort'], 'commerce_products_featured_idx');
        });
    }

    public function down(): void
    {
        Schema::table('commerce_products', function (Blueprint $table) {
            $table->dropIndex('commerce_products_featured_idx');
            $table->dropColumn(['image_key', 'category', 'featured']);
        });
    }
};
