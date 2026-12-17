<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // Commerce was retired before 1.1 stable. Keep the original migration identity
    // for old dev databases and backups, but never register the removed package.
    public function up(): void {}

    public function down(): void {}
};
