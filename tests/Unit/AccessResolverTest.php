<?php

namespace Tests\Unit;

use App\Services\Access\AccessResolver;
use App\Services\Access\AccessWindow;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AccessResolverTest extends TestCase
{
    public function test_expiring_one_library_preserves_other_libraries_and_other_servers(): void
    {
        $windows = [
            new AccessWindow(1, 'movies', 'allow', 10, 20),
            new AccessWindow(1, 'music', 'allow', 10, null),
            new AccessWindow(2, 'movies', 'allow', 10, null),
        ];
        $resolver = new AccessResolver;
        $this->assertSame(['movies', 'music'], $resolver->resolve(1, $windows, 19)['libraries']);
        $this->assertSame(20, $resolver->resolve(1, $windows, 19)['next_at']);
        $this->assertSame(['music'], $resolver->resolve(1, $windows, 20)['libraries']);
        $this->assertSame(['movies'], $resolver->resolve(2, $windows, 20)['libraries']);
        $this->assertSame([], $resolver->resolve(3, $windows, 20)['libraries']);
    }

    public function test_deny_wins_and_expiring_exception_restores_underlying_all_scope(): void
    {
        $windows = [
            new AccessWindow(1, null, 'allow', 10, null),
            new AccessWindow(1, 'movies', 'allow', 10, null),
            new AccessWindow(1, 'movies', 'deny', 10, 20),
        ];
        $resolver = new AccessResolver;
        $this->assertTrue($resolver->resolve(1, $windows, 19)['all']);
        $this->assertSame(['movies'], $resolver->resolve(1, $windows, 19)['excluded']);
        $this->assertSame([], $resolver->resolve(1, $windows, 20)['excluded']);
        $this->assertFalse($resolver->resolve(1, $windows, 20, 'suspended')['all']);
        $this->assertSame('suspended', $resolver->resolve(1, $windows, 20, 'suspended')['blocked']);
    }

    public function test_all_deny_wins_and_future_trial_starts_at_its_boundary(): void
    {
        $windows = [
            new AccessWindow(1, 'movies', 'allow', 10, 20),
            new AccessWindow(1, null, 'deny', 15, 17),
        ];
        $resolver = new AccessResolver;
        $this->assertSame([], $resolver->resolve(1, $windows, 9)['libraries']);
        $this->assertSame(10, $resolver->resolve(1, $windows, 9)['next_at']);
        $this->assertSame(['movies'], $resolver->resolve(1, $windows, 10)['libraries']);
        $this->assertSame([], $resolver->resolve(1, $windows, 15)['libraries']);
        $this->assertSame(['movies'], $resolver->resolve(1, $windows, 17)['libraries']);
        $this->assertSame([], $resolver->resolve(1, $windows, 20)['libraries']);
    }

    public function test_invalid_window_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AccessWindow(1, null, 'allow', 20, 20);
    }
}
