<?php

namespace App\Services;

use App\Jobs\SendPush;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Push notifications to members' phones and browsers (Web Push, VAPID).
 * The push itself is empty: the push service (Google, Apple, Mozilla,
 * Microsoft) only wakes the device, and the service worker fetches the
 * words from Clubarr with the member's own sign-in. So no text ever passes
 * through the push service, and nothing needs encrypting for it.
 */
class WebPush
{
    /** Only real push services: a browser cannot make Clubarr post anywhere else. */
    public const HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'];

    public static function enabled(): bool
    {
        return app(SiteSettings::class)->get('push_enabled') !== '0' && extension_loaded('openssl');
    }

    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['port']) || strlen($endpoint) > 1000) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /** The public key browsers subscribe with (base64url); made the first time. */
    public function publicKey(): string
    {
        $this->keys();

        return (string) app(SiteSettings::class)->get('push_public_key');
    }

    /** Keeps the words for the device to fetch, and wakes the member's devices (on the queue). */
    public function tell(User $user, string $title, string $body): void
    {
        try {
            if (! self::enabled() || ! PushSubscription::where('user_id', $user->id)->exists()) {
                return;
            }
            DB::table('push_messages')->insert([
                'user_id' => $user->id, 'title' => mb_substr($title, 0, 150), 'body' => mb_substr(trim(preg_replace('/\s+/', ' ', $body) ?? ''), 0, 300), 'created_at' => now(),
            ]);
            SendPush::dispatch($user->id);
        } catch (Throwable $e) {
            report($e); // never in the way of the mail and Discord message
        }
    }

    /** Wakes each device; gone ones (404/410) are removed. */
    public function wake(User $user): void
    {
        foreach (PushSubscription::where('user_id', $user->id)->get() as $subscription) {
            if (! self::allowedEndpoint($subscription->endpoint)) {
                $subscription->delete();

                continue;
            }
            try {
                $response = Http::timeout(10)->withoutRedirecting()->withHeaders([
                    'TTL' => '86400', 'Urgency' => 'normal',
                    'Authorization' => 'vapid t='.$this->jwt($subscription->endpoint).', k='.$this->publicKey(),
                ])->withBody('', 'application/octet-stream')->post($subscription->endpoint);
                if (in_array($response->status(), [404, 410], true)) {
                    $subscription->delete();
                } elseif ($response->successful()) {
                    $subscription->forceFill(['last_used_at' => now()])->save();
                }
            } catch (Throwable) {
                // Next time, then.
            }
        }
    }

    /**
     * The words waiting for this member (the last day's, each once).
     *
     * @return list<array{title: string, body: string}>
     */
    public function inbox(User $user): array
    {
        $rows = DB::table('push_messages')->where('user_id', $user->id)->whereNull('fetched_at')->where('created_at', '>', now()->subDay())->orderBy('id')->limit(5)->get();
        DB::table('push_messages')->whereIn('id', $rows->pluck('id'))->update(['fetched_at' => now()]);
        DB::table('push_messages')->where('created_at', '<', now()->subDays(2))->delete();

        return $rows->map(fn ($r) => ['title' => (string) $r->title, 'body' => (string) $r->body])->values()->all();
    }

    /** A VAPID token (ES256) for the push service of this endpoint. */
    private function jwt(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $from = (string) app(SiteSettings::class)->get('mail_from_address');
        $claims = ['aud' => 'https://'.$parts['host'], 'exp' => time() + 12 * 3600, 'sub' => filled($from) ? 'mailto:'.$from : url('/')];
        $input = $this->b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR)).'.'.$this->b64(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        openssl_sign($input, $der, $this->keys(), OPENSSL_ALGO_SHA256);

        return $input.'.'.$this->b64($this->rawSignature((string) $der));
    }

    /** The private key; the pair is made once and kept in the settings (the private one encrypted). */
    private function keys(): \OpenSSLAsymmetricKey
    {
        $settings = app(SiteSettings::class);
        $pem = (string) $settings->get('push_private_key');
        $key = $pem !== '' ? openssl_pkey_get_private($pem) : false;
        if ($key === false) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            if ($key === false || ! openssl_pkey_export($key, $pem)) {
                throw new \RuntimeException('Could not make the push keys.');
            }
            $ec = openssl_pkey_get_details($key)['ec'];
            $public = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
            $settings->set(['push_private_key' => $pem, 'push_public_key' => $this->b64($public)]);
        }

        return $key;
    }

    /** openssl gives a DER sequence of r and s; JWS wants r and s as 32 bytes each. */
    private function rawSignature(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $int = substr($der, $offset + 2, $length);
            $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $out;
    }

    private function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
