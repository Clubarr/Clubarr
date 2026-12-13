<?php

namespace Tests\Unit;

use App\Services\SeasonalEffects;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class SeasonalEffectsTest extends TestCase
{
    public function test_automatic_schedule_has_deterministic_holiday_precedence(): void
    {
        $this->assertSame('christmas', SeasonalEffects::preset([], new DateTimeImmutable('2026-12-13')));
        $this->assertSame('new-year', SeasonalEffects::preset([], new DateTimeImmutable('2027-01-01')));
        $this->assertSame('halloween', SeasonalEffects::preset([], new DateTimeImmutable('2026-10-31')));
        $this->assertSame('autumn', SeasonalEffects::preset([], new DateTimeImmutable('2026-09-20')));
    }

    public function test_manual_and_off_modes_do_not_fall_back_to_automatic(): void
    {
        $date = new DateTimeImmutable('2026-12-13');
        $this->assertSame('spring', SeasonalEffects::preset(['mode' => 'manual', 'preset' => 'spring'], $date));
        $this->assertNull(SeasonalEffects::preset(['mode' => 'manual', 'preset' => 'invalid'], $date));
        $this->assertNull(SeasonalEffects::preset(['mode' => 'off'], $date));
    }
}
