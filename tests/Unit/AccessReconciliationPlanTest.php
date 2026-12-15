<?php

namespace Tests\Unit;

use App\Enums\AccountStatus;
use App\Services\Access\AccessReconciliationPlan;
use PHPUnit\Framework\TestCase;

class AccessReconciliationPlanTest extends TestCase
{
    private function plan(?array $current, array $desired, AccountStatus $status = AccountStatus::Active, bool $known = true, bool $capability = true, ?array $verifiedCatalogue = null, bool $engineClosed = false, bool $protected = false): array
    {
        return (new AccessReconciliationPlan)->forAccount($status, $known, $current, $desired, $capability, $verifiedCatalogue, $engineClosed, $protected);
    }

    private function desired(bool $all = false, array $libraries = [], array $excluded = [], ?string $blocked = null): array
    {
        return ['all' => $all, 'libraries' => $libraries, 'excluded' => $excluded, 'blocked' => $blocked];
    }

    public function test_identical_scopes_require_no_change_and_partial_loss_retains_other_libraries(): void
    {
        $this->assertSame('none', $this->plan(['films', 'music'], $this->desired(libraries: ['music', 'films']))['action']);
        $result = $this->plan(['films', 'music'], $this->desired(libraries: ['music']), verifiedCatalogue: ['films', 'music']);
        $this->assertSame('change_libraries', $result['action']);
        $this->assertSame(['music'], $result['libraries']);
    }

    public function test_empty_scope_disables_account_and_never_means_all_libraries(): void
    {
        $this->assertSame('disable', $this->plan(['films'], $this->desired())['action']);
        $this->assertSame('disable', $this->plan(null, $this->desired())['action']);
        $this->assertSame('manual_review', $this->plan([], $this->desired())['action']);
    }

    public function test_unknown_scope_pending_and_protected_accounts_are_never_modified(): void
    {
        $this->assertSame('manual_review', $this->plan(null, $this->desired(true), known: false)['action']);
        $this->assertSame('manual_review', $this->plan(null, $this->desired(true), status: AccountStatus::Pending)['action']);
        $this->assertSame('manual_review', $this->plan(null, $this->desired(true), protected: true)['action']);
        $this->assertSame('manual_review', $this->plan(['films'], $this->desired(blocked: 'member_blocked'))['action']);
    }

    public function test_all_minus_one_requires_verified_catalogue_and_driver_capability(): void
    {
        $desired = $this->desired(true, excluded: ['films']);
        $this->assertSame('manual_review', $this->plan(null, $desired)['action']);
        $this->assertSame('manual_review', $this->plan(null, $desired, capability: false, verifiedCatalogue: ['films', 'music'])['action']);
        $this->assertSame(['music'], $this->plan(null, $desired, verifiedCatalogue: ['films', 'music'])['libraries']);
        $this->assertSame('disable', $this->plan(null, $desired, verifiedCatalogue: ['films'])['action']);
    }

    public function test_only_engine_owned_closure_can_be_reopened_with_verified_scope(): void
    {
        $desired = $this->desired(libraries: ['films']);
        $this->assertSame('manual_review', $this->plan(['films'], $desired, status: AccountStatus::Disabled)['action']);
        $this->assertSame('manual_review', $this->plan(['films'], $desired, status: AccountStatus::Disabled, engineClosed: true)['action']);
        $this->assertSame('enable', $this->plan(['films'], $desired, status: AccountStatus::Disabled, verifiedCatalogue: ['films'], engineClosed: true)['action']);
        $this->assertSame('manual_review', $this->plan(['films'], $desired, status: AccountStatus::Disabled, verifiedCatalogue: ['films'], engineClosed: true, protected: true)['action']);
    }

    public function test_unverified_or_missing_libraries_never_produce_a_change(): void
    {
        $desired = $this->desired(libraries: ['music']);
        $this->assertSame('manual_review', $this->plan(['films'], $desired)['action']);
        $this->assertSame('manual_review', $this->plan(['films'], $desired, verifiedCatalogue: ['films'])['action']);
        $this->assertSame('manual_review', $this->plan(['films'], $this->desired(true, excluded: ['removed']), verifiedCatalogue: ['films'])['action']);
        $this->assertSame('manual_review', $this->plan(['films'], $this->desired(libraries: ['']), verifiedCatalogue: ['films'])['action']);
    }

    public function test_reopening_cannot_restore_a_different_saved_scope(): void
    {
        $desired = $this->desired(libraries: ['films']);
        foreach ([null, ['music'], ['films', 'music']] as $saved) {
            $plan = $this->plan($saved, $desired, status: AccountStatus::Disabled, verifiedCatalogue: ['films', 'music'], engineClosed: true);
            $this->assertSame('manual_review', $plan['action']);
            $this->assertSame('restore_scope_mismatch', $plan['reason']);
        }
    }
}
