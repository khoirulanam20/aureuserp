<?php

namespace Webkul\Support\Filament\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;

/**
 * Rejects a document that waits for approval and sends it back to draft. The model must use HasApprovalSteps.
 */
class RejectAction extends Action
{
    protected bool|Closure $hasDatabaseTransactions = true;

    public static function getDefaultName(): ?string
    {
        return 'reject_level';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('support::approval.actions.reject.label'))
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->modalDescription(__('support::approval.actions.reject.description'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('support::approval.actions.reject.reason'))
                    ->required()
                    ->maxLength(1000),
            ])
            ->visible(fn (Model $record): bool => $record->canApproveCurrentStep(Auth::user()))
            ->action(function (Model $record, array $data, Component $livewire): void {
                try {
                    $record->rejectCurrentStep(Auth::user(), $data['reason']);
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
                    ->title(__('support::approval.actions.reject.notification'))
                    ->send();
            });
    }
}
