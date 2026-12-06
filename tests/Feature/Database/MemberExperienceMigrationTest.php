<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Updating from 0.31 (Phase 3): three empty columns, every member and setting kept, and undone cleanly. */
class MemberExperienceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2027_01_10_000100_member_experience_preferences.php';

    public function test_existing_members_keep_everything_when_the_columns_come_and_go(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['locale', 'notification_preferences', 'onboarding']));

        // Back to 0.31: a member saved then, without the new columns.
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]));
        $this->assertFalse(Schema::hasColumn('users', 'locale'));
        $this->assertFalse(Schema::hasColumn('users', 'notification_preferences'));
        $this->assertFalse(Schema::hasColumn('users', 'onboarding'));
        $id = DB::table('users')->insertGetId([
            'name' => 'Anna', 'email' => 'anna@example.com', 'password' => bcrypt('Member-pass-1'),
            'digest' => true, 'newsletter' => false, 'episode_alerts' => true, 'access_expires_at' => now()->addMonth(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // The update.
        $this->assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]));
        $member = User::findOrFail($id);
        $this->assertNull($member->locale);
        $this->assertNull($member->notification_preferences);
        $this->assertNull($member->onboarding);
        $this->assertTrue($member->digest);
        $this->assertFalse($member->newsletter);
        $this->assertSame('anna@example.com', $member->email);

        // The new values round-trip as arrays.
        $member->forceFill(['locale' => 'da', 'notification_preferences' => ['requests' => ['discord' => false]], 'onboarding' => ['device' => 'tv', 'done' => []]])->save();
        $member->refresh();
        $this->assertSame(['requests' => ['discord' => false]], $member->notification_preferences);
        $this->assertSame('tv', $member->onboarding['device']);
    }
}
