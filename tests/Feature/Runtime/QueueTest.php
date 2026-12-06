<?php

namespace Tests\Feature\Runtime;

use App\Jobs\QueueNames;
use App\Jobs\SendAdminAlert;
use App\Jobs\SendAnnouncement;
use App\Jobs\SendNewsletter;
use App\Notifications\PasswordResetLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use ReflectionClass;
use Tests\TestCase;

/** The queue's settings against the jobs that run on it. */
class QueueTest extends TestCase
{
    public function test_a_job_is_never_handed_out_again_while_it_may_still_run(): void
    {
        // Laravel: retry_after must be longer than any job's timeout, or a long job runs twice.
        $retryAfter = (int) config('queue.connections.database.retry_after');
        foreach (glob(app_path('Jobs/*.php')) ?: [] as $file) {
            $class = 'App\\Jobs\\'.basename($file, '.php');
            $reflection = new ReflectionClass($class);
            if (! $reflection->implementsInterface(ShouldQueue::class) || ! $reflection->hasProperty('timeout')) {
                continue;
            }
            $timeout = (int) ($reflection->getProperty('timeout')->getDefaultValue() ?? 60);
            $this->assertGreaterThan($timeout, $retryAfter, $class.' may run '.$timeout.' s; retry_after is '.$retryAfter.' s.');
        }
    }

    public function test_the_container_works_every_queue_and_critical_work_never_waits_behind_bulk(): void
    {
        $config = (string) file_get_contents(base_path('docker/supervisord.conf'));
        preg_match_all('/queue:work --queue=([a-z,]+)/', $config, $workers);
        $this->assertCount(2, $workers[1], 'two queue workers');
        $this->assertEqualsCanonicalizing(QueueNames::all(), array_merge(...array_map(fn ($list) => explode(',', $list), $workers[1])));
        foreach ($workers[1] as $list) {
            $queues = explode(',', $list);
            $this->assertFalse(in_array(QueueNames::BULK, $queues, true) && in_array(QueueNames::CRITICAL, $queues, true), 'bulk and critical share a worker');
        }
    }

    public function test_jobs_go_on_the_right_queue(): void
    {
        $this->assertSame(QueueNames::BULK, (new SendAnnouncement(1))->queue);
        $this->assertSame(QueueNames::BULK, (new SendNewsletter(1))->queue);
        $this->assertSame(QueueNames::CRITICAL, (new SendAdminAlert('x'))->queue);
        // An alert changes nothing, so it may be tried again: with growing waits.
        $alert = new SendAdminAlert('x');
        $this->assertSame(4, $alert->tries);
        $this->assertSame([30, 120, 600], $alert->backoff);
        $this->assertSame(QueueNames::CRITICAL, (new PasswordResetLink('token', 'https://club.example.com/reset'))->queue);
    }
}
