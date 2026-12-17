<?php

use App\Services\CommerceRetirementGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // This runs BEFORE any historical Commerce migration that could modify existing data.
        app(CommerceRetirementGuard::class)->assertSafe(DB::connection());
    }

    public function down(): void {}
};
