<?php

namespace App\Commerce\Security;

use App\Commerce\Orders\Order;
use App\Models\User;
use App\Security\Enforcer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

/** R10: invoke before checkout creation; pending cap must be checked under the member row lock. */
final class CheckoutAbuse
{
    public const MEMBER_LIMIT = 5;

    public const IP_LIMIT = 20;

    public const PENDING_LIMIT = 3;

    public function allow(User $member, ?string $ip): bool
    {
        $memberKey = 'commerce:checkout:member:'.$member->id;
        $ipKey = 'commerce:checkout:ip:'.hash_hmac('sha256', $ip ?? 'unknown', (string) config('app.key'));
        $memberCount = RateLimiter::hit($memberKey, 60);
        $ipCount = RateLimiter::hit($ipKey, 60);
        if ($memberCount <= self::MEMBER_LIMIT && $ipCount <= self::IP_LIMIT) {
            return true;
        }

        $denials = RateLimiter::hit('commerce:checkout:denials:'.$member->id, 60);
        if ($denials >= 3 && Cache::add('commerce:checkout:alert:'.$member->id, true, 600)) {
            app(Enforcer::class)->event($member, 'commerce', 'commerce_checkout_abuse', null, null,
                __('Repeated checkout rate limit violations'), ['category' => 'checkout_rate_limit'], now(), 30);
        }

        return false;
    }

    /** Caller must hold the buyer row lock and count only new requests, not idempotent retries. */
    public function assertPendingCapacity(User $member): void
    {
        if (Order::query()->where('user_id', $member->id)->whereIn('status', ['pending', 'requires_action'])->count() >= self::PENDING_LIMIT) {
            throw new InvalidArgumentException('Too many pending orders.');
        }
    }
}
