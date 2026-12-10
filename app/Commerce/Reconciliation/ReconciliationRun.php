<?php

namespace App\Commerce\Reconciliation;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $gateway_account_id
 * @property string $kind reference|discovery
 * @property string $scope pending|payments
 * @property string $status running|completed|failed
 * @property ?array<string, int> $counts
 * @property Carbon $started_at
 * @property ?Carbon $finished_at
 */
final class ReconciliationRun extends Model
{
    protected $table = 'commerce_reconciliation_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['counts' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
