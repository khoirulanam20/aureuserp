<?php

namespace Webkul\Support\Traits;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Webkul\Security\Models\User;

/**
 * Multi-level approval of a document: it waits at one level at a time and is only confirmed after the last level approves.
 *
 * The levels are copied from the settings when the document is submitted, so changing the settings
 * never changes a document that is already waiting. Needs a nullable JSON `approval_steps` column and HasChatter.
 */
trait HasApprovalSteps
{
    public function initializeHasApprovalSteps(): void
    {
        $this->mergeCasts(['approval_steps' => 'array']);
    }

    abstract protected function isApprovalEnabled(): bool;

    /**
     * @return array<int, array{name: string, approver_ids: array<int, int|string>, min_amount: float|int|string|null}>
     */
    abstract protected function approvalLevels(): array;

    /**
     * The amount compared with the level thresholds, in the company currency.
     */
    abstract protected function approvalAmount(): float;

    abstract protected function isInApprovalState(): bool;

    abstract protected function confirmAfterApproval(): void;

    abstract protected function returnToDraftAfterRejection(): void;

    public function usesApprovalLevels(): bool
    {
        return $this->isApprovalEnabled() && $this->approvalLevels() !== [];
    }

    /**
     * Starts the approval. Returns false when no level applies to the amount, so the document needs no approval.
     */
    public function submitForApproval(): bool
    {
        $amount = $this->approvalAmount();

        $steps = collect($this->approvalLevels())
            ->filter(fn (array $level): bool => $amount >= (float) ($level['min_amount'] ?? 0))
            ->map(fn (array $level): array => [
                'name'         => $level['name'],
                'approver_ids' => array_map('intval', $level['approver_ids']),
                'approved_by'  => null,
                'approved_at'  => null,
            ])
            ->values()
            ->all();

        $this->clearApproval();

        if ($steps === []) {
            return false;
        }

        $this->forceFill(['approval_steps' => $steps])->save();

        $this->requestCurrentApproval();

        return true;
    }

    /**
     * @return array{name: string, approver_ids: array<int, int>, approved_by: ?int, approved_at: ?string}|null
     */
    public function currentApprovalStep(): ?array
    {
        return collect($this->approval_steps)->first(fn (array $step): bool => blank($step['approved_by']));
    }

    /**
     * False once the approval setting is off, so a document that was waiting can be confirmed directly again.
     */
    public function isAwaitingApproval(): bool
    {
        return $this->isInApprovalState()
            && $this->currentApprovalStep() !== null
            && $this->isApprovalEnabled();
    }

    public function canApproveCurrentStep(?User $user): bool
    {
        return $user !== null
            && $this->isAwaitingApproval()
            && in_array((int) $user->id, $this->currentApprovalStep()['approver_ids'], true);
    }

    /**
     * Approves the current level, and confirms the document when that was the last one.
     */
    public function approveCurrentStep(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->lockForApprovalBy($user);

            $steps = $this->approval_steps;

            $index = collect($steps)->search(fn (array $step): bool => blank($step['approved_by']));

            $steps[$index]['approved_by'] = $user->id;
            $steps[$index]['approved_at'] = now()->toDateTimeString();

            $this->forceFill(['approval_steps' => $steps])->save();

            $this->closeApprovalActivities();

            $this->addMessage(['type' => 'note', 'body' => __('support::approval.chatter.approved', ['level' => e($steps[$index]['name'])])]);

            if ($this->currentApprovalStep() === null) {
                $this->confirmAfterApproval();

                return;
            }

            $this->requestCurrentApproval();
        });
    }

    public function rejectCurrentStep(User $user, string $reason): void
    {
        DB::transaction(function () use ($user, $reason): void {
            $this->lockForApprovalBy($user);

            $this->addMessage(['type' => 'note', 'body' => __('support::approval.chatter.rejected', [
                'level'  => e($this->currentApprovalStep()['name']),
                'reason' => e($reason),
            ])]);

            $this->clearApproval();

            $this->returnToDraftAfterRejection();
        });
    }

    public function clearApproval(): void
    {
        if ($this->approval_steps === null) {
            return;
        }

        $this->closeApprovalActivities();

        $this->forceFill(['approval_steps' => null])->save();
    }

    /**
     * Label of the waiting status, such as "Waiting: Manager (1/2)".
     */
    public function approvalProgressLabel(): ?string
    {
        if (! $this->isAwaitingApproval()) {
            return null;
        }

        return __('support::approval.waiting', [
            'level'   => $this->currentApprovalStep()['name'],
            'current' => collect($this->approval_steps)->whereNotNull('approved_by')->count() + 1,
            'total'   => count($this->approval_steps),
        ]);
    }

    /**
     * Rereads the document under a row lock, so two approvers clicking at once cannot both act on the same level.
     */
    private function lockForApprovalBy(User $user): void
    {
        static::withoutGlobalScopes()->whereKey($this->getKey())->lockForUpdate()->first();

        $this->refresh();

        if (! $this->canApproveCurrentStep($user)) {
            throw new AuthorizationException(__('support::approval.not-your-turn'));
        }
    }

    private function requestCurrentApproval(): void
    {
        $step = $this->currentApprovalStep();

        foreach ($step['approver_ids'] as $approverId) {
            $this->addActivity([
                'log_name'    => 'approval',
                'assigned_to' => $approverId,
                'summary'     => __('support::approval.chatter.requested', ['level' => $step['name']]),
            ]);
        }
    }

    private function closeApprovalActivities(): void
    {
        $this->activities()->where('log_name', 'approval')->delete();
    }
}
