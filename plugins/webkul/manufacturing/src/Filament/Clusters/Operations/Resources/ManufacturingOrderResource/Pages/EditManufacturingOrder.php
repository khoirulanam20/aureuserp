<?php

namespace Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Webkul\Chatter\Filament\Actions\ChatterAction;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\CancelAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\CheckAvailabilityAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\ConfirmAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\DoneAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\PlanAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\Print\PrintLabelsAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\Print\PrintMOAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\StartAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\UnplanAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Actions\WeighingApprovalAction;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource;
use Webkul\Manufacturing\Models\Move;
use Webkul\Support\Filament\Actions\ApproveAction;
use Webkul\Support\Filament\Actions\RejectAction;
use Webkul\Support\Filament\Concerns\HasRepeaterColumnManager;
use Webkul\Support\Traits\HasRecordNavigationTabs;
use Webkul\Support\Traits\RefreshesRecordState;

class EditManufacturingOrder extends EditRecord
{
    use HasRecordNavigationTabs, HasRepeaterColumnManager;
    use RefreshesRecordState;

    protected ?bool $hasDatabaseTransactions = true;

    protected static string $resource = ManufacturingOrderResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->reference ?: __('manufacturing::filament/clusters/operations/resources/manufacturing-order/pages/edit-manufacturing-order.title');
    }

    /**
     * @var array<array-key, array{byproduct_id: int|string, to_produce: float|string}>
     */
    protected array $actualByproducts = [];

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['destination_location_id'] = $data['final_location_id'] ?? $data['destination_location_id'] ?? null;

        $this->actualByproducts = Arr::pull($data, 'actual_byproducts') ?? [];

        return $data;
    }

    /**
     * Weighed numbers before the save, to drop approvals that no longer match them.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $weighingBeforeSave = null;

    protected function beforeSave(): void
    {
        $this->weighingBeforeSave = $this->getRecord()->needsWeighingApproval() ? $this->getRecord()->weighingSnapshot() : null;
    }

    /**
     * Components whose consumed quantity the user typed since the last save.
     *
     * @var array<int, int>
     */
    public array $typedComponentIds = [];

    /**
     * The components are saved before the order, and a changed quantity producing then recalculates them:
     * put back the quantities the user typed. On an actual-quantity order they are weighed, so they also count as consumed
     * and later saves leave them alone.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $typedQuantities = $record->rawMaterialMoves()->whereKey($this->typedComponentIds)->pluck('quantity', 'id');

        $record = parent::handleRecordUpdate($record, $data);

        $record->rawMaterialMoves()
            ->whereKey($typedQuantities->keys())
            ->get()
            ->each(fn (Move $move) => $move->update([
                'quantity'  => $typedQuantities[$move->id],
                'is_picked' => $move->is_picked || $record->billOfMaterial?->uses_actual_quantity,
            ]));

        if (! in_array($record->state, [ManufacturingOrderState::DRAFT, ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL], true)) {
            $record->assertOutputWithinInput();
        }

        $this->typedComponentIds = [];

        return $record;
    }

    protected function afterSave(): void
    {
        $this->getRecord()->refresh()->applyActualByproductQuantities($this->actualByproducts);

        if ($this->weighingBeforeSave !== null && $this->weighingBeforeSave != $this->getRecord()->weighingSnapshot()) {
            $this->getRecord()->resetWeighingApproval();
        }

        $this->getRecord()->logTotalLossWarning();
    }

    protected function getSavedNotification(): Notification
    {
        return Notification::make()
            ->success()
            ->title(__('manufacturing::filament/clusters/operations/resources/manufacturing-order/pages/edit-manufacturing-order.notification.title'))
            ->body(__('manufacturing::filament/clusters/operations/resources/manufacturing-order/pages/edit-manufacturing-order.notification.body'));
    }

    protected function configureAction(Action $action): void
    {
        if ($action instanceof ChatterAction) {
            $action
                ->record($this->getRecord())
                ->recordTitle($this->getRecordTitle());

            return;
        }

        parent::configureAction($action);
    }

    protected function getHeaderActions(): array
    {
        return [
            ChatterAction::make()
                ->record($this->getRecord())
                ->resource(static::$resource)
                ->activityPlans($this->getRecord()->activityPlans()),
            WeighingApprovalAction::forSlot('raw_material'),
            WeighingApprovalAction::forSlot('milling'),
            DoneAction::make('done'),
            ApproveAction::make(),
            RejectAction::make(),
            ConfirmAction::make('confirm'),
            CheckAvailabilityAction::make('check_availability'),
            PlanAction::make('plan'),
            UnplanAction::make('unplan'),
            StartAction::make('start'),
            CancelAction::make('cancel'),
            ActionGroup::make([
                PrintMOAction::make(),
                PrintLabelsAction::make(),
            ])
                ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order/pages/edit-manufacturing-order.header-actions.print.label'))
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->button(),
        ];
    }

    public function updateForm(): void
    {
        $this->fillForm();

        $this->rememberData();
    }
}
