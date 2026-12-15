<?php

namespace Tests\Unit;

use App\Services\Access\AccessResolver;
use App\Services\Access\AccessRenewalPeriod;
use App\Services\Access\AccessWindow;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AccessLifecycleTest extends TestCase
{
    public function test_overlap_skips_expiry_that_does_not_change_access(): void
    {
        $windows = [
            new AccessWindow(1, 'movies', 'allow', 10, 20),
            new AccessWindow(1, 'movies', 'allow', 15, 30),
            new AccessWindow(1, 'music', 'allow', 10, null),
            new AccessWindow(2, 'movies', 'allow', 10, null),
        ];
        $resolver = new AccessResolver;
        $change = $resolver->nextEffectiveChange(1, $windows, 16);
        $this->assertSame(30, $change['at']);
        $this->assertSame(['movies', 'music'], $change['before']['libraries']);
        $this->assertSame(['music'], $change['after']['libraries']);
        $this->assertNull($resolver->nextEffectiveChange(2, $windows, 16));
    }

    public function test_contiguous_renewal_has_no_gap(): void
    {
        $windows = [
            new AccessWindow(1, 'movies', 'allow', 10, 20),
            new AccessWindow(1, 'movies', 'allow', 20, 40),
        ];
        $this->assertSame(40, (new AccessResolver)->nextEffectiveChange(1, $windows, 19)['at']);
    }

    public function test_exception_expiry_changes_symbolic_all_scope(): void
    {
        $windows = [
            new AccessWindow(1, null, 'allow', 10, null),
            new AccessWindow(1, 'movies', 'deny', 10, 20),
        ];
        $resolver = new AccessResolver;
        $change = $resolver->nextEffectiveChange(1, $windows, 19);
        $this->assertSame(20, $change['at']);
        $this->assertSame(['movies'], $change['before']['excluded']);
        $this->assertSame([], $change['after']['excluded']);
        $this->assertNull($resolver->nextEffectiveChange(1, $windows, 19, 'suspended'));
    }

    public function test_renewal_never_discards_remaining_time_or_backdates_late_access(): void
    {
        $period = new AccessRenewalPeriod;
        $this->assertSame(['start' => 100, 'end' => 130], $period->following(100, 90, 30));
        $this->assertSame(['start' => 100, 'end' => 130], $period->following(100, 100, 30));
        $this->assertSame(['start' => 110, 'end' => 140], $period->following(100, 110, 30));
    }

    public function test_lifetime_cannot_be_renewed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AccessRenewalPeriod)->following(null, 100, 30);
    }

    public function test_invalid_duration_cannot_create_a_period(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AccessRenewalPeriod)->following(100, 100, 0);
    }
}
