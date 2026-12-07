<?php

namespace App\Console\Commands;

use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Services\SiteSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily: forgets IP addresses, old media devices and old security history
 * after the retention set under Settings → Security (privacy by default:
 * IPs 30 days, devices 180, security events 365).
 */
class SecurityCleanup extends Command
{
    protected $signature = 'clubarr:security-cleanup';

    protected $description = 'Clear IPs, devices and security history past their retention';

    public function handle(SiteSettings $settings): int
    {
        $days = fn (string $key, int $default) => max(1, (int) ($settings->get($key) ?? $default));
        $ipBefore = now()->subDays($days('security_ip_retention_days', 30));
        $ips = PlaySession::query()->where('started_at', '<', $ipBefore)->where(fn ($q) => $q->whereNotNull('ip')->orWhereNotNull('country'))->update(['ip' => null, 'country' => null]);
        MemberDevice::query()->where('last_seen_at', '<', $ipBefore)->whereNotNull('last_ip')->update(['last_ip' => null, 'last_country' => null]);
        $devices = MemberDevice::query()->where('last_seen_at', '<', now()->subDays($days('security_device_retention_days', 180)))->where('trusted', false)->where('blocked', false)->delete();
        $events = 0;
        if (Schema::hasTable('security_events')) {
            $before = now()->subDays($days('security_event_retention_days', 365));
            $events = DB::table('security_events')->where('last_seen_at', '<', $before)->whereIn('status', ['resolved', 'dismissed'])->delete();
            // Never a held action or a suspension still to be ended: the member would stay out for good.
            DB::table('enforcement_actions')->where('created_at', '<', $before)->where('status', '!=', 'awaiting')
                ->where(fn ($q) => $q->where('action', '!=', 'suspend')->orWhereNotNull('reverted_at')->orWhere('status', '!=', 'done'))->delete();
        }
        $this->info("Cleared {$ips} IPs, {$devices} devices, {$events} security events.");

        return self::SUCCESS;
    }
}
