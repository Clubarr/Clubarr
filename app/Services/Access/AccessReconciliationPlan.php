<?php

namespace App\Services\Access;

use App\Enums\AccountStatus;

/** Pure advisory planner. A plan is never authorization to execute a driver call. */
final class AccessReconciliationPlan
{
    /**
     * A non-null catalogue must be independently verified by the future coordinator.
     * Engine closure and protection flags must come from persisted, checked evidence.
     *
     * @param  list<string>|null  $current
     * @param  array{all: bool, libraries: list<string>, excluded: list<string>, blocked: ?string}  $desired
     * @param  list<string>|null  $verifiedCatalogue
     * @return array{action: string, libraries: list<string>|null, reason: ?string}
     */
    public function forAccount(AccountStatus $status, bool $known, ?array $current, array $desired, bool $canChangeLibraries, ?array $verifiedCatalogue = null, bool $engineClosed = false, bool $protected = false, bool $atomicRestore = false): array
    {
        if ($protected || $status === AccountStatus::Pending || ($desired['blocked'] !== null && $desired['blocked'] !== 'denied')) {
            return $this->review('protected_account');
        }
        if (! $known || $current === [] || ($current !== null && ! $this->validIds($current))) {
            return $this->review('unknown_current_scope');
        }
        if (! $this->validIds($desired['libraries']) || ! $this->validIds($desired['excluded'])
            || ($desired['all'] && $desired['libraries'] !== [])
            || (! $desired['all'] && $desired['excluded'] !== [])
            || ($desired['blocked'] === 'denied' && ($desired['all'] || $desired['libraries'] !== []))) {
            return $this->review('invalid_desired_scope');
        }

        $wanted = $desired['all'] ? null : $this->sorted($desired['libraries']);
        if ($desired['all'] && $desired['excluded'] !== []) {
            if ($verifiedCatalogue === null || ! $this->validIds($verifiedCatalogue)
                || array_diff($desired['excluded'], $verifiedCatalogue) !== []) {
                return $this->review('unverified_catalogue');
            }
            $wanted = $this->sorted(array_diff($verifiedCatalogue, $desired['excluded']));
        }
        $current = $current === null ? null : $this->sorted($current);
        if ($status === AccountStatus::Disabled) {
            if ($wanted === []) {
                return $this->result('none', []);
            }
            if (! $engineClosed) {
                return $this->review('closure_not_owned');
            }
            if ($wanted !== null && ! $this->catalogueContains($verifiedCatalogue, $wanted)) {
                return $this->review('unverified_catalogue');
            }

            // AccessManager::enableOne restores the saved scope, not the proposed one.
            if ($current !== $wanted && ! $atomicRestore) {
                return $this->review('restore_scope_mismatch');
            }

            return $this->result('enable', $wanted);
        }

        if ($wanted === []) {
            return $this->result('disable', []);
        }
        if ($current === $wanted) {
            return $this->result('none', $wanted);
        }
        if (! $canChangeLibraries) {
            return $this->review('driver_unsupported');
        }
        if ($wanted !== null && ! $this->catalogueContains($verifiedCatalogue, $wanted)) {
            return $this->review('unverified_catalogue');
        }

        return $this->result('change_libraries', $wanted);
    }

    private function validIds(array $ids): bool
    {
        if (! array_is_list($ids)) {
            return false;
        }
        foreach ($ids as $id) {
            if (! is_string($id) || trim($id) === '') {
                return false;
            }
        }

        return true;
    }

    private function catalogueContains(?array $catalogue, array $wanted): bool
    {
        return $catalogue !== null && $this->validIds($catalogue) && array_diff($wanted, $catalogue) === [];
    }

    /** @param array<int, string> $ids
     * @return list<string>
     */
    private function sorted(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);

        return $ids;
    }

    /** @return array{action: string, libraries: list<string>|null, reason: ?string} */
    private function review(string $reason): array
    {
        return $this->result('manual_review', null, $reason);
    }

    /** @param list<string>|null $libraries
     * @return array{action: string, libraries: list<string>|null, reason: ?string}
     */
    private function result(string $action, ?array $libraries, ?string $reason = null): array
    {
        return ['action' => $action, 'libraries' => $libraries, 'reason' => $reason];
    }
}
