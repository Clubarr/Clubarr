<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_requests', function (Blueprint $table) {
            $table->string('submission_key', 32)->nullable();
            $table->unique(['user_id', 'submission_key']);
        });
    }

    public function down(): void
    {
        Schema::table('media_requests', function (Blueprint $table) {
            // MySQL/MariaDB use this index for the user_id foreign key: give it its own before removing this one.
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->index('user_id');
            }
            $table->dropUnique(['user_id', 'submission_key']);
            $table->dropColumn('submission_key');
        });
    }
};
