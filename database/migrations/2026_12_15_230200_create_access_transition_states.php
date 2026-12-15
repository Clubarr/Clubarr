<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_member_states', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary('user_id');
            $table->string('authority', 16)->default('legacy');
            $table->unsignedBigInteger('version');
            $table->string('revision', 64);
            $table->timestamps();
        });

        Schema::create('access_account_states', function (Blueprint $table) {
            $table->foreignId('server_account_id')->constrained()->cascadeOnDelete();
            $table->primary('server_account_id');
            $table->unsignedBigInteger('desired_version');
            $table->json('desired_scope');
            $table->unsignedBigInteger('applied_version')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('access_member_states')->where('authority', '!=', 'legacy')->exists()
            || DB::table('access_account_states')->whereNotNull('applied_version')->exists()) {
            throw new \RuntimeException('Cannot discard active access authority or applied state.');
        }

        Schema::dropIfExists('access_account_states');
        Schema::dropIfExists('access_member_states');
    }
};
