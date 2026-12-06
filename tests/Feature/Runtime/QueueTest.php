<?php

namespace Tests\Feature\Runtime;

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
}
