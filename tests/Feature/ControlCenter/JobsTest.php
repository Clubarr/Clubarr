<?php

namespace Tests\Feature\ControlCenter;

use App\Jobs\QueueNames;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Jobs\JobErrors;
use App\Services\Jobs\JobHistory;
use App\Services\Jobs\JobManager;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class ControlCenterTestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public bool $fail = false) {}

    public function handle(): void
    {
        if ($this->fail) {
            throw new RuntimeException('Could not reach https://seerr.test/api?apikey=topsecret for anna@example.com in /app/app/Jobs/Thing.php:12');
        }
    }
}

/** The job manager: history with timings, failed jobs without secrets, and retries that happen once. */
class JobsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function work(string $queue = QueueNames::DEFAULT): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true, '--stop-when-empty' => true]);
    }

    public function test_jobs_that_run_are_recorded_with_their_timings_and_outcome(): void
    {
        ControlCenterTestJob::dispatch()->onQueue(QueueNames::DEFAULT);
        ControlCenterTestJob::dispatch(true)->onQueue(QueueNames::BULK);
        $this->actingAs($this->admin);
        $current = $this->studio('/admin/jobs', 'AdminJobs')->json('props');
        $this->assertSame(2, collect($current['live'])->count());
        $this->assertSame('ControlCenterTestJob', $current['live'][0]['name']);
        $this->assertSame(1, collect($current['queues'])->firstWhere('name', 'bulk')['waiting']);

        $this->work();
        $this->work(QueueNames::BULK);

        $runs = DB::table('job_runs')->orderBy('id')->get();
        $this->assertSame(['done', 'failed'], $runs->pluck('status')->all());
        $this->assertSame(['default', 'bulk'], $runs->pluck('queue')->all());
        $this->assertNotNull($runs[0]->duration_ms);
        $this->assertStringNotContainsString('topsecret', (string) $runs[1]->error);
        $this->assertStringNotContainsString('anna@example.com', (string) $runs[1]->error);

        $timings = $this->studio('/admin/jobs?tab=timings', 'AdminJobs')->json('props.timings');
        $this->assertSame(2, $timings[0]['runs']);
        $this->assertSame(1, $timings[0]['failed']);
        $bulk = $this->studio('/admin/jobs?tab=timings&queue=bulk', 'AdminJobs')->json('props.timings');
        $this->assertSame([1, 1, 'bulk'], [$bulk[0]['runs'], $bulk[0]['failed'], $bulk[0]['queue']]);
        $history = $this->studio('/admin/jobs?tab=history&status=failed', 'AdminJobs')->json('props.history');
        $this->assertCount(1, $history);

        // History is kept 14 days.
        DB::table('job_runs')->update(['started_at' => now()->subDays(15)]);
        $this->assertSame(2, JobHistory::prune());
    }

    public function test_queue_overview_aggregates_ready_delayed_and_reserved_jobs_in_one_query(): void
    {
        $this->travelTo(now()->startOfSecond());
        $now = now()->getTimestamp();
        DB::table('jobs')->insert([
            ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now - 60, 'created_at' => $now - 60],
            ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now + 60, 'created_at' => $now],
            ['queue' => 'default', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => $now, 'available_at' => $now, 'created_at' => $now],
        ]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $rows = collect(app(JobManager::class)->queues())->keyBy('name');
            $queries = collect(DB::getQueryLog())->filter(fn ($row) => preg_match('/from\s+["`]?jobs["`]?\b/i', $row['query']));
            $this->assertCount(1, $queries);
            $this->assertSame([1, 1, 1, 60], [$rows['default']['waiting'], $rows['default']['delayed'], $rows['default']['running'], $rows['default']['oldest_wait_seconds']]);
            $this->assertSame(0, $rows['bulk']['waiting']);
        } finally {
            DB::disableQueryLog();
        }
        config(['queue.default' => 'sync']);
        $this->assertNull(app(JobManager::class)->queues()[0]['waiting']);
    }

    public function test_failed_jobs_show_a_clean_error_and_are_retried_once(): void
    {
        ControlCenterTestJob::dispatch(true);
        $this->work();
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->actingAs($this->admin);

        $page = $this->studio('/admin/jobs?tab=failed', 'AdminJobs');
        $failed = $page->json('props.failed.rows.0');
        $this->assertSame('ControlCenterTestJob', $failed['name']);
        $this->assertTrue($failed['retryable']);
        $this->assertStringStartsWith('RuntimeException: Could not reach', $failed['error']);
        $page->assertDontSee('topsecret')->assertDontSee('anna@example.com')->assertDontSee('/app/app/Jobs')->assertDontSee('Stack trace');

        $this->post('/admin/jobs/retry', ['uuid' => $failed['uuid']])->assertRedirect();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertTrue(AuditLog::where('action', 'job.retried')->exists());
        // A second click finds nothing to retry and puts nothing on the queue again.
        $this->post('/admin/jobs/retry', ['uuid' => $failed['uuid']])->assertSessionHasErrors('uuid');
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_retry_all_and_forget(): void
    {
        ControlCenterTestJob::dispatch(true);
        ControlCenterTestJob::dispatch(true);
        $this->work();
        $this->work();
        $this->actingAs($this->admin);
        $this->post('/admin/jobs/retry-all', [])->assertSessionHasErrors('confirm');
        $this->post('/admin/jobs/retry-all', ['queue' => 'default', 'confirm' => true])->assertRedirect();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(2, DB::table('jobs')->count());

        $this->work();
        $uuid = (string) DB::table('failed_jobs')->value('uuid');
        $this->post('/admin/jobs/forget', ['uuid' => $uuid])->assertRedirect();
        $this->assertSame(0, DB::table('failed_jobs')->where('uuid', $uuid)->count());
        $this->assertTrue(AuditLog::where('action', 'job.forgotten')->exists());
    }

    public function test_a_job_whose_class_is_gone_is_not_retried(): void
    {
        DB::table('failed_jobs')->insert(['uuid' => '11111111-1111-1111-1111-111111111111', 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\Removed', 'data' => ['commandName' => 'App\\Jobs\\Removed', 'command' => 'x']]),
            'exception' => "Error: gone\n#0 /app/x.php", 'failed_at' => now()]);
        $this->actingAs($this->admin);
        $this->studio('/admin/jobs?tab=failed', 'AdminJobs')->assertJsonPath('props.failed.rows.0.retryable', false);
        $this->post('/admin/jobs/retry', ['uuid' => '11111111-1111-1111-1111-111111111111'])->assertSessionHasErrors('uuid');
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_viewers_without_jobs_permission_cannot_retry(): void
    {
        $auditor = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::AUDITOR]);
        $this->actingAs($auditor);
        $this->get('/admin/jobs')->assertOk();
        $this->post('/admin/jobs/retry-all', ['confirm' => true])->assertForbidden();
        $this->post('/admin/jobs/forget', ['uuid' => '11111111-1111-1111-1111-111111111111'])->assertForbidden();
    }

    public function test_errors_are_cleaned(): void
    {
        $this->assertSame('ConnectException: token=[redacted] failed for [email] at [file]',
            JobErrors::fromStored("GuzzleHttp\\Exception\\ConnectException: token=abc123 failed for bob@example.org at /var/www/app/Http/X.php:44\nStack trace:\n#0 ..."));
        $this->assertSame(300, mb_strlen(JobErrors::clean(str_repeat('x', 500))));
    }
}
