<?php

namespace App\Console\Commands;

use App\Services\Backups;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Throwable;

/**
 * A copy of the database in /config/backups (the newest 7 are kept, or as
 * set under Backups), and in the second folder when one is set.
 *
 * --scheduled: run every ten minutes by the scheduler; makes a copy only
 * when the schedule under Backups (daily at 03:41 unless changed) says so.
 *
 * --before-update: run by the container before it migrates. Only when there
 * are migrations to run, a copy named clubarr-before-update-… is made first,
 * so an update can always be undone (Settings → Backups lists it). If that
 * copy can't be made, the command fails and the container does not migrate.
 */
class BackupDatabase extends Command
{
    protected $signature = 'clubarr:backup {--before-update : Only when migrations are waiting, and named for the update} {--scheduled : Only when the schedule under Backups says one is due}';

    protected $description = 'Copy the database to the backups folder';

    public function handle(Backups $backups, Migrator $migrator): int
    {
        if (! Backups::supported()) {
            $this->warn('Not SQLite: back up the database with its own tools.');

            return self::SUCCESS;
        }
        if ($this->option('scheduled') && ! Backups::due()) {
            return self::SUCCESS;
        }
        if (! $this->option('before-update')) {
            $this->info('Saved '.$backups->automatic().'.');

            return self::SUCCESS;
        }

        $pending = $this->pending($migrator);
        if ($pending === 0) {
            $this->line('Clubarr: the database is up to date; no backup needed before migrating.');

            return self::SUCCESS;
        }
        try {
            $name = $backups->beforeUpdate();
        } catch (Throwable $e) {
            $this->error('Clubarr: could not back up the database before '.$pending.' migration(s): '.class_basename($e).'. Not migrating.');

            return self::FAILURE;
        }
        $this->info('Clubarr: saved '.$name.' before '.$pending.' migration(s). Restore it under Settings → Backups if the update goes wrong.');

        return self::SUCCESS;
    }

    /** Migrations not run yet on a database that has data; 0 for a new, empty one (nothing to keep). */
    private function pending(Migrator $migrator): int
    {
        if (! $migrator->repositoryExists()) {
            return 0;
        }
        $ran = $migrator->getRepository()->getRan();
        if ($ran === []) {
            return 0;
        }
        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);

        return count(array_diff(array_keys($files), $ran));
    }
}
