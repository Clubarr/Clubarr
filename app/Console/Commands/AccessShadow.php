<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Access\AccessReconciliationPreview;
use App\Services\Access\AccessTransitionState;
use App\Services\Access\LegacyAccessShadow;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class AccessShadow extends Command
{
    protected $signature = 'clubarr:access-shadow {member : Existing member ID} {--import : Create an immutable legacy snapshot first} {--plan : Show a read-only reconciliation assessment} {--checkpoint= : Store a matching local review revision}';

    protected $description = 'Compare legacy and proposed access without changing server rights';

    public function handle(LegacyAccessShadow $shadow, AccessReconciliationPreview $preview, AccessTransitionState $states): int
    {
        $memberId = filter_var($this->argument('member'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($memberId === false || ! User::members()->whereKey($memberId)->exists()) {
            $this->error('Member not found.');

            return self::FAILURE;
        }
        $revision = $this->option('checkpoint');
        if ($revision !== null) {
            if ($this->option('plan') || $this->option('import') || ! is_string($revision)) {
                $this->error('Checkpoint, import and plan must be separate operations.');

                return self::FAILURE;
            }
            try {
                $state = $states->checkpoint($memberId, $revision);
            } catch (ValidationException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
            $this->line(json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }
        if ($this->option('plan')) {
            if ($this->option('import')) {
                $this->error('Import and plan must be separate operations.');

                return self::FAILURE;
            }
            $this->line(json_encode($preview->forMember($memberId), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::FAILURE; // Advisory only; activation is never authorized.
        }
        if ($this->option('import')) {
            $shadow->import($memberId);
        }

        $result = $shadow->compare($memberId);
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $result['ready'] ? self::SUCCESS : self::FAILURE;
    }
}
