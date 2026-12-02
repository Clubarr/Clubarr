<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The mail log (what was sent; the words encrypted, and only for mails
 * without private links), newsletters, and who wants them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sent_mails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to', 255)->index();
            $table->string('subject', 500);
            $table->string('kind', 60)->nullable();
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
        Schema::create('newsletters', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 150);
            $table->text('body');
            $table->boolean('include_new')->default(false);
            $table->string('status', 20)->default('draft'); // draft | scheduled | sending | sent
            $table->timestamp('send_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('newsletter')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('newsletter'));
        Schema::dropIfExists('newsletters');
        Schema::dropIfExists('sent_mails');
    }
};
