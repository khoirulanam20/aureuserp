<?php

namespace Webkul\Manufacturing\Filament\Clusters\Operations\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Models\Order;

/**
 * One supervisor's weighing approval on a milling order: shows the slot's status and approves or revokes it.
 */
class WeighingApprovalAction extends Action
{
    protected string $slot = 'milling';

    public static function forSlot(string $slot): static
    {
        return static::make("weighing_approval_{$slot}")->slot($slot);
    }

    public function slot(string $slot): static
    {
        $this->slot = $slot;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(fn (): string => __("manufacturing::system.order.weighing-slots.{$this->slot}"))
            ->badge(fn (Order $record): string => __('manufacturing::filament/clusters/operations/actions/weighing-approval.'.($this->isApproved($record) ? 'approved' : 'pending')))
            ->badgeColor(fn (Order $record): string => $this->isApproved($record) ? 'success' : 'gray')
            ->icon(fn (Order $record): string => $this->isApproved($record) ? 'heroicon-o-check-badge' : 'heroicon-o-scale')
            ->color(fn (Order $record): string => $this->isApproved($record) ? 'success' : 'gray')
            ->tooltip(fn (Order $record): ?string => $this->isApproved($record)
                ? __('manufacturing::filament/clusters/operations/actions/weighing-approval.approved-by', [
                    'name' => $record->weighingApprover($this->slot)?->name,
                    'date' => $record->{"{$this->slot}_approved_at"}?->format('d M Y H:i'),
                ])
                : null)
            ->requiresConfirmation()
            ->modalHeading(fn (Order $record): string => __('manufacturing::filament/clusters/operations/actions/weighing-approval.'.($this->isApproved($record) ? 'revoke' : 'approve').'.heading', [
                'role' => __("manufacturing::system.order.weighing-slots.{$this->slot}"),
            ]))
            ->modalDescription(fn (Order $record): string => __('manufacturing::filament/clusters/operations/actions/weighing-approval.'.($this->isApproved($record) ? 'revoke' : 'approve').'.description'))
            ->modalSubmitActionLabel(fn (Order $record): string => __('manufacturing::filament/clusters/operations/actions/weighing-approval.'.($this->isApproved($record) ? 'revoke' : 'approve').'.submit'))
            ->disabled(fn (Order $record): bool => ! $record->canApproveWeighing($this->slot, Auth::user()) && ! $record->canRevokeWeighing($this->slot, Auth::user()))
            ->action(function (Order $record, Component $livewire): void {
                $user = Auth::user();

                if ($record->canRevokeWeighing($this->slot, $user)) {
                    $record->revokeWeighing($this->slot);
                } elseif ($record->canApproveWeighing($this->slot, $user)) {
                    if ($this->hasUnsavedWeighing($record, $livewire)) {
                        Notification::make()
                            ->warning()
                            ->title(__('manufacturing::filament/clusters/operations/actions/weighing-approval.unsaved.title'))
                            ->body(__('manufacturing::filament/clusters/operations/actions/weighing-approval.unsaved.body'))
                            ->send();

                        return;
                    }

                    $record->approveWeighing($this->slot, $user);
                } else {
                    return;
                }

                $record->refresh();

                $livewire->updateForm();

                Notification::make()
                    ->success()
                    ->title(__('manufacturing::filament/clusters/operations/actions/weighing-approval.notification'))
                    ->send();
            })
            ->visible(fn (Order $record): bool => $record->needsWeighingApproval());
    }

    /**
     * Whether the edit form holds weighed numbers that differ from the saved ones, so an approval would sign numbers nobody sees.
     */
    private function hasUnsavedWeighing(Order $record, Component $livewire): bool
    {
        if (! $livewire instanceof EditRecord || $record->state !== ManufacturingOrderState::DRAFT) {
            return false;
        }

        $data = $livewire->data ?? [];
        $saved = $record->weighingSnapshot();

        $form = [
            'quantity'   => (float) ($data['quantity'] ?? $saved['quantity']),
            'components' => collect($data['rawMaterialMoves'] ?? [])
                ->mapWithKeys(fn (array $row, string $key): array => [(int) str_replace('record-', '', $key) => (float) ($row['product_uom_qty'] ?? 0)])
                ->all(),
            'byproducts' => array_key_exists('actual_byproducts', $data)
                ? collect($data['actual_byproducts'] ?? [])->mapWithKeys(fn (array $row): array => [(int) $row['byproduct_id'] => (float) ($row['to_produce'] ?? 0)])->all()
                : $saved['byproducts'],
        ];

        return $form != $saved;
    }

    private function isApproved(Order $record): bool
    {
        return filled($record->{"{$this->slot}_approved_by"});
    }
}
