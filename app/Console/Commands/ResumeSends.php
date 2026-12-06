<?php

namespace App\Console\Commands;

use App\Jobs\SendAnnouncement;
use App\Jobs\SendNewsletter;
use App\Models\Announcement;
use App\Models\Newsletter;
use App\Services\SendLease;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every few minutes: messages and newsletters whose send stopped (a restart,
 * a crash: the lease ran out) go back on the queue, and go on from the last
 * member sent to. A send that was queued but never started is put back after
 * half an hour.
 */
class ResumeSends extends Command
{
    protected $signature = 'clubarr:resume-sends';

    protected $description = 'Go on with messages and newsletters whose sending stopped';

    public function handle(): int
    {
        $resumed = 0;
        foreach (Announcement::query()->whereNotNull('sent_at')->whereNull('finished_at')->where(fn (Builder $q) => $this->stopped($q, 'sent_at'))->pluck('id') as $id) {
            SendAnnouncement::dispatch($id);
            $resumed++;
        }
        foreach (Newsletter::query()->where('status', 'sending')->where(fn (Builder $q) => $this->stopped($q, 'updated_at'))->pluck('id') as $id) {
            SendNewsletter::dispatch($id);
            $resumed++;
        }
        if ($resumed > 0) {
            $this->info('Clubarr: '.$resumed.' stopped send(s) put back on the queue.');
        }

        return self::SUCCESS;
    }

    /** @param Builder<covariant \Illuminate\Database\Eloquent\Model> $query */
    private function stopped(Builder $query, string $started): void
    {
        $query->where('send_lease_until', '<', now())
            ->orWhere(fn (Builder $never) => $never->whereNull('send_lease_until')->where($started, '<', now()->subSeconds(SendLease::LEASE * 6)));
    }
}
