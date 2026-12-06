<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5: Seerr's id for a request made through Clubarr, so a workflow can approve or decline it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('seerr_request_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_requests', function (Blueprint $table) {
            $table->dropColumn('seerr_request_id');
        });
    }
};
