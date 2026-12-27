<?php

namespace Webkul\Support\Filament\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;

/**
 * Approves the level a document is waiting at. The model must use HasApprovalSteps.
 */
class ApproveAction extends Action
{
    protected bool|Closure $hasDatabaseTransactions = true;

    public static function getDefaultName(): ?string
    {
        return 'approve_level';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('support::approval.actions.approve.label'))
            ->icon('heroicon-o-check')
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription(fn (Model $record): ?string => $record->approvalProgressLabel())
            ->visible(fn (Model $record): bool => $record->canApproveCurrentStep(Auth::user()))
            ->action(function (Model $record, Component $livewire): void {
                try {
                    $record->approveCurrentStep(Auth::user());
                } catch (Throwable $e) {
                    Notification::make()
                        ->danger()
                        ->body($e->getMessage())
                        ->send();

                    $this->halt(shouldRollBackDatabaseTransaction: true);
                }

                $record->refresh();

                $livewire->updateForm();

                Notification::make()
                    ->success()
                    ->title(__('support::approval.actions.approve.notification'))
                    ->body($record->approvalProgressLabel())
                    ->send();
            });
    }
}
