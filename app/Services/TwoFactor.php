<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Cache\Lock;
use Illuminate\Cache\NoLock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

final class TwoFactor
{
    private const WINDOW = 8;

    public function __construct(private Google2FA $totp) {}

    public function verify(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $code): bool
    {
        if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return false;
        }
        // Keep the replay markers from previous installations, including during an upgrade.
        $key = 'filament:auth:app_authentication:code:'.hash('sha256', $secret);
        $legacy = 'filament.app_authentication_codes.'.md5($secret);
        $lock = Cache::lock($key.':lock', 60);
        if (! $lock instanceof Lock || $lock instanceof NoLock) {
            return false;
        }

        return (bool) $lock->get(function () use ($secret, $code, $key, $legacy, $lock): bool {
            $last = $this->totp->getTimestamp() - self::WINDOW - 1;
            foreach ([$key, $legacy] as $entry) {
                $cached = Cache::get($entry);
                if ($cached !== null) {
                    if (! is_int($cached) && (! is_string($cached) || ! ctype_digit($cached))) {
                        return false;
                    }
                    $last = max($last, (int) $cached);
                }
            }
            $matched = $this->totp->verifyKeyNewer($secret, $code, $last, self::WINDOW);

            return is_int($matched) && $matched > $last && $lock->isOwnedByCurrentProcess()
                && Cache::forever($legacy, $matched) && Cache::forever($key, $matched);
        });
    }

    /** @return list<string> */
    public function replaceRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($index = 0; $index < 8; $index++) {
            $codes[] = Str::random(10).'-'.Str::random(10);
        }
        $user->saveAppAuthenticationRecoveryCodes(array_map(fn (string $code) => Hash::make($code), $codes));

        return $codes;
    }

    public function consumeRecoveryCode(User $user, #[SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if ($locked === null || $locked->disabled_at !== null || $locked->app_authentication_secret !== $user->app_authentication_secret
                || $locked->getAuthPassword() !== $user->getAuthPassword()) {
                return false;
            }
            $remaining = [];
            $accepted = false;
            foreach ($locked->app_authentication_recovery_codes ?? [] as $hash) {
                if (Hash::check($code, $hash)) {
                    $accepted = true;
                } else {
                    $remaining[] = $hash;
                }
            }
            if ($accepted) {
                $locked->saveAppAuthenticationRecoveryCodes($remaining);
            }

            return $accepted;
        });
    }
}
