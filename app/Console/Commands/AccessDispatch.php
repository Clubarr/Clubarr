<?php

namespace App\Console\Commands;

use App\Services\Access\AccessEnforcement;
use App\Services\Access\AccessRenewalRules;
use App\Services\Access\AccessTransitionState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class AccessDispatch extends Command
{
    protected $signature = 'clubarr:access-dispatch {operation=run : run, activate, rollback, retry, opt-in or opt-out}
        {member?} {--revision=} {--server=* : Local ID=verified system ID}
        {--membership=} {--actor=} {--reason=}';

    protected $description = 'Run due access versions or explicitly administer a reviewed member';

    public function handle(AccessTransitionState $states, AccessEnforcement $engine, AccessRenewalRules $renewals): int
    {
        $op = $this->argument('operation');
        if ($op !== 'rollback' && config('clubarr.access_engine') !== true) {
            $this->error('Access Engine is off.');

            return self::FAILURE;
        }
        $id = filter_var($this->argument('member'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($op === 'run' && $this->argument('member') === null) {
            $failed = false;
            DB::table('access_member_states')->where('authority', 'engine')->whereNull('claimed_at')
                ->where('due_at', '<=', now()->getTimestamp())->chunkById(100, function ($rows) use ($engine, &$failed) {
                    foreach ($rows as $state) {
                        try {
                            if (! $engine->run((int) $state->user_id, (int) $state->version)) {
                                $failed = true;
                            }
                        } catch (Throwable $error) {
                            report($error);
                            $failed = true;
                        }
                    }
                }, 'user_id');

            return $failed ? self::FAILURE : self::SUCCESS;
        }
        if ($id === false) {
            return self::INVALID;
        }
        if (in_array($op, ['activate', 'rollback'], true)) {
            $pins = [];
            foreach ($this->option('server') as $pair) {
                if (! preg_match('/^([1-9][0-9]*)=(\S+)$/D', $pair, $parts) || isset($pins[$parts[1]])) {
                    return self::INVALID;
                }
                $pins[$parts[1]] = $parts[2];
            }
            $states->activate($id, (string) $this->option('revision'), $pins, $op === 'rollback');

            return self::SUCCESS;
        }
        if (in_array($op, ['opt-in', 'opt-out'], true)) {
            $renewals->setOptIn((int) $this->option('actor'), $id, (int) $this->option('membership'),
                $op === 'opt-in', (string) $this->option('reason'));

            return self::SUCCESS;
        }
        if ($op === 'retry') {
            $state = DB::table('access_member_states')->where('authority', 'engine')->where('user_id', $id)->whereNull('claimed_at');
            $version = (clone $state)->value('version');
            if ($version !== null && $state->where('version', $version)->update(['failures' => 0, 'due_at' => now()->getTimestamp()])) {
                DB::table('access_account_states')->whereIn('server_account_id', DB::table('server_accounts')->select('id')->where('user_id', $id))
                    ->update(['attempts' => 0, 'retry_at' => null]);

                return $engine->run($id, (int) $version) ? self::SUCCESS : self::FAILURE;
            }
        }

        return self::INVALID;
    }
}
