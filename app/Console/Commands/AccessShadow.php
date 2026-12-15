<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Access\LegacyAccessShadow;
use Illuminate\Console\Command;

class AccessShadow extends Command
{
    protected $signature = 'clubarr:access-shadow {member : Existing member ID} {--import : Create an immutable legacy snapshot first}';

    protected $description = 'Compare legacy and proposed access without changing server rights';

    public function handle(LegacyAccessShadow $shadow): int
    {
        $memberId = filter_var($this->argument('member'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($memberId === false || ! User::members()->whereKey($memberId)->exists()) {
            $this->error('Member not found.');

            return self::FAILURE;
        }
        if ($this->option('import')) {
            $shadow->import($memberId);
        }

        $result = $shadow->compare($memberId);
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $result['ready'] ? self::SUCCESS : self::FAILURE;
    }
}
