<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Support\ActiveSlot;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActiveSlotTest extends TestCase
{
    use DatabaseMigrations;

    public function test_active_slot_uniqueness_and_release_work_on_the_current_database(): void
    {
        Schema::create('commerce_test_slots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('line_id');
            $table->unsignedTinyInteger('active_slot')->nullable();
            $table->unique(['member_id', 'line_id', 'active_slot'], 'commerce_test_slots_uq');
        });

        try {
            $first = DB::table('commerce_test_slots')->insertGetId(['member_id' => 1, 'line_id' => 2]);
            $second = DB::table('commerce_test_slots')->insertGetId(['member_id' => 1, 'line_id' => 2]);
            $other = DB::table('commerce_test_slots')->insertGetId(['member_id' => 1, 'line_id' => 3]);

            DB::transaction(function () use ($first, $second, $other): void {
                $this->assertTrue(ActiveSlot::claim(DB::table('commerce_test_slots')->where('id', $first)));
                $this->assertFalse(ActiveSlot::claim(DB::table('commerce_test_slots')->where('id', $second)));
                // A failed unique claim must not abort the surrounding PostgreSQL transaction.
                $this->assertTrue(ActiveSlot::claim(DB::table('commerce_test_slots')->where('id', $other)));
                $this->assertTrue(ActiveSlot::release(DB::table('commerce_test_slots')->where('id', $first)));
                $this->assertTrue(ActiveSlot::claim(DB::table('commerce_test_slots')->where('id', $second)));
                $this->assertFalse(ActiveSlot::release(DB::table('commerce_test_slots')->where('id', $first)));
            });

            $this->assertDatabaseHas('commerce_test_slots', ['id' => $first, 'active_slot' => null]);
            $this->assertDatabaseHas('commerce_test_slots', ['id' => $second, 'active_slot' => 1]);
        } finally {
            Schema::dropIfExists('commerce_test_slots');
        }
    }
}
