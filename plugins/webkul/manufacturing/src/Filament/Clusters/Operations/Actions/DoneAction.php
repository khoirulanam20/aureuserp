<?php

namespace Webkul\Manufacturing\Filament\Clusters\Operations\Actions;

use Closure;
use Exception;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Livewire\Component;
use Throwable;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Facades\Manufacturing as ManufacturingFacade;
use Webkul\Manufacturing\Models\Order;
use Webkul\Support\Filament\Forms\Components\Repeater;
use Webkul\Support\Filament\Forms\Components\Repeater\TableColumn as RepeaterTableColumn;

class DoneAction extends Action
{
    protected bool|Closure $hasDatabaseTransactions = true;

    /**
     * Issues the order would have once prepared, computed without saving anything.
     *
     * @var array{consumption: array, quantity: array, reservations: array}|null
     */
    protected ?array $preview = null;

    public static function getDefaultName(): ?string
    {
        return 'manufacturing.order.done';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('manufacturing::filament/clusters/operations/actions/done.label'))
            ->label(function (Order $record) {
                if (
                    $record->quantity_producing == 0
                    || $record->quantity_producing == $record->quantity
                ) {
                    return __('manufacturing::filament/clusters/operations/actions/done.label');
                }

                return __('manufacturing::filament/clusters/operations/actions/done.partial-label');
            })
            ->modal(fn (Order $record) => $this->hasAnyCondition($record))
            ->mountUsing(function (Order $record, Schema $form): void {
                try {
                    $this->preview = $this->computePreview($record);
                } catch (Throwable $e) {
                    Notification::make()
                        ->danger()
                        ->body($e->getMessage())
                        ->send();

                    $this->halt();

                    return;
                }

                $form->fill($this->buildFormData($record));
            })
            ->form($this->buildForm())
            ->extraModalFooterActions(fn (Order $record) => $this->getExtraFooterActions($record))
            ->action(function (Order $record, Component $livewire, array $data): void {
                $this->executeDone($record, $livewire, $this->acknowledgedReservations($data));
            })
            ->hidden(fn () => ! in_array($this->getRecord()->state, [
                ManufacturingOrderState::CONFIRMED,
                ManufacturingOrderState::PROGRESS,
                ManufacturingOrderState::TO_CLOSE,
            ]));
    }

    /**
     * Fill the quantities to produce and consume, as Produce needs them before completing the order.
     */
    private function prepare(Order $record): void
    {
        $record->checkSnUniqueness();

        if (! float_is_zero($record->quantity_producing, precisionRounding: $record->uom->rounding)) {
            $record->rawMaterialMoves
                ->filter(fn ($move) => $move->manual_consumption && ! $move->is_picked)
                ->each(fn ($move) => $move->update(['is_picked' => true]));
        } elseif ($record->autoProductionChecks()) {
            $record->setQuantities();
        }

        $record->refresh();

        $record->assertOutputWithinInput();

        $record->assertComponentsInStock();
    }

    /**
     * Prepare a copy of the order and roll it back, so opening or cancelling the dialog never changes the order.
     *
     * @return array{consumption: array, quantity: array, reservations: array}
     */
    private function computePreview(Order $record): array
    {
        $copy = $record->fresh();

        DB::beginTransaction();

        try {
            $this->prepare($copy);

            return $this->collectIssues($copy);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @return array{consumption: array, quantity: array, reservations: array}
     */
    private function getIssues(Order $record): array
    {
        if ($this->preview !== null) {
            return $this->preview;
        }

        if (! $this->isDialogOpen($record)) {
            return $this->collectIssues($record);
        }

        try {
            return $this->preview = $this->computePreview($record);
        } catch (Throwable) {
            return $this->preview = $this->collectIssues($record);
        }
    }

    /**
     * @return array{consumption: array, quantity: array, reservations: array}
     */
    private function collectIssues(Order $record): array
    {
        return [
            'consumption'  => $record->getConsumptionIssues(),
            'quantity'     => $record->getQuantityProducedIssues(),
            'reservations' => $record->getReservationConflicts(),
        ];
    }

    private function isDialogOpen(Order $record): bool
    {
        return in_array($record->state, [
            ManufacturingOrderState::CONFIRMED,
            ManufacturingOrderState::PROGRESS,
            ManufacturingOrderState::TO_CLOSE,
        ]) && collect($this->getLivewire()->mountedActions ?? [])->contains('name', $this->getName());
    }

    private function hasAnyCondition(Order $record): bool
    {
        return $this->hasConsumptionIssues($record)
            || $this->hasQuantityIssues($record)
            || $this->hasReservationConflicts($record);
    }

    public function getModalHeading(): string|Htmlable
    {
        $record = $this->getRecord();

        if ($record instanceof Order && $this->hasReservationConflicts($record)) {
            return __('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.heading');
        }

        if ($record instanceof Order && $this->hasConsumptionIssues($record)) {
            return __('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.heading');
        }

        if ($record instanceof Order && $this->hasQuantityIssues($record)) {
            return __('manufacturing::filament/clusters/operations/actions/done.modal.produced-warning.heading');
        }

        return parent::getModalHeading();
    }

    public function getModalDescription(): string|Htmlable|null
    {
        $record = $this->getRecord();

        $descriptions = $record instanceof Order ? array_filter([
            $this->hasReservationConflicts($record) ? __('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.description') : null,
            match (true) {
                $this->hasConsumptionIssues($record) => __('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.description'),
                $this->hasQuantityIssues($record)    => __('manufacturing::filament/clusters/operations/actions/done.modal.produced-warning.description'),
                default                              => null,
            },
        ]) : [];

        return $descriptions === [] ? parent::getModalDescription() : implode(' ', $descriptions);
    }

    public function getModalSubmitActionLabel(): string
    {
        $record = $this->getRecord();

        if ($record instanceof Order && $this->hasReservationConflicts($record)) {
            return __('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.actions.continue.label');
        }

        if ($record instanceof Order && $this->hasConsumptionIssues($record)) {
            return __('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.actions.confirm.label');
        }

        return parent::getModalSubmitActionLabel();
    }

    /**
     * @return array<Action>
     */
    private function getExtraFooterActions(Order $record): array
    {
        if ($this->hasConsumptionIssues($record)) {
            return [
                Action::make('set-quantities')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.actions.set-quantities.label'))
                    ->color('gray')
                    ->cancelParentActions()
                    ->databaseTransaction()
                    ->action(function (Order $record, Component $livewire): void {
                        $this->setQuantities($record, $livewire);
                    }),
            ];
        }

        return [];
    }

    private function buildFormData(Order $record): array
    {
        $data = [];

        if ($this->hasConsumptionIssues($record)) {
            $data['consumed_moves_issues'] = $this->getConsumedMovesData($record);
        }

        if ($this->hasReservationConflicts($record)) {
            $data['reservation_conflicts'] = collect($this->getIssues($record)['reservations'])
                ->map(fn (array $conflict) => [
                    ...$conflict,
                    'quantity' => Number::format($conflict['quantity'], maxPrecision: 4),
                ])
                ->all();

            $data['acknowledged_reservations'] = json_encode(array_column($this->getIssues($record)['reservations'], 'quantity', 'key'));
        }

        return $data;
    }

    /**
     * What the dialog showed when it was opened, so reservations made since then are not used without a warning.
     *
     * @return array<string, float>
     */
    private function acknowledgedReservations(array $data): array
    {
        return json_decode($data['acknowledged_reservations'] ?? '', true) ?: [];
    }

    private function buildForm(): array
    {
        return [
            Hidden::make('acknowledged_reservations'),
            $this->makeReservationConflictsRepeater(),
            $this->makeConsumedIssuesRepeater(),
        ];
    }

    private function hasConsumptionIssues(Order $record): bool
    {
        return ! empty($this->getIssues($record)['consumption']);
    }

    private function hasQuantityIssues(Order $record): bool
    {
        return ! empty($this->getIssues($record)['quantity']);
    }

    private function hasReservationConflicts(Order $record): bool
    {
        return ! empty($this->getIssues($record)['reservations']);
    }

    private function makeReservationConflictsRepeater(): Repeater
    {
        return Repeater::make('reservation_conflicts')
            ->hiddenLabel()
            ->deletable(false)
            ->addable(false)
            ->reorderable(false)
            ->visible(fn (Order $record) => $this->hasReservationConflicts($record))
            ->table([
                RepeaterTableColumn::make('component')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.form.component')),
                RepeaterTableColumn::make('quantity')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.form.quantity')),
                RepeaterTableColumn::make('uom')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.form.uom')),
                RepeaterTableColumn::make('document')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.form.document')),
            ])
            ->schema([
                TextEntry::make('component')->hiddenLabel(),
                TextEntry::make('quantity')->hiddenLabel(),
                TextEntry::make('uom')->hiddenLabel(),
                TextEntry::make('document')->hiddenLabel(),
            ]);
    }

    private function makeConsumedIssuesRepeater(): Repeater
    {
        return Repeater::make('consumed_moves_issues')
            ->hiddenLabel()
            ->deletable(false)
            ->addable(false)
            ->reorderable(false)
            ->visible(fn (Order $record) => $this->hasConsumptionIssues($record))
            ->table([
                RepeaterTableColumn::make('product_name')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.form.product')),
                RepeaterTableColumn::make('uom')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.form.uom')),
                RepeaterTableColumn::make('to_consume')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.form.to-consume')),
                RepeaterTableColumn::make('consumed')
                    ->label(__('manufacturing::filament/clusters/operations/actions/done.modal.consumption-warning.form.consumed')),
            ])
            ->schema([
                TextEntry::make('product_name')->hiddenLabel(),
                TextEntry::make('uom')->hiddenLabel(),
                TextEntry::make('to_consume')->hiddenLabel(),
                TextEntry::make('consumed')->hiddenLabel(),
            ]);
    }

    private function getConsumedMovesData(Order $record): array
    {
        return collect($this->getIssues($record)['consumption'])
            ->map(fn ($issue) => [
                'product_name' => $issue[1]->name,
                'to_consume'   => $issue[3],
                'consumed'     => $issue[2],
                'uom'          => $issue[1]->uom->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, float>  $acknowledgedReservations
     */
    private function executeDone(Order $record, Component $livewire, array $acknowledgedReservations, bool $useExpectedQuantities = false): void
    {
        try {
            DB::transaction(function () use ($record, $acknowledgedReservations, $useExpectedQuantities): void {
                $this->prepare($record);

                if ($useExpectedQuantities) {
                    $this->consumeExpectedQuantities($record);
                }

                $this->assertReservationsAcknowledged($record, $acknowledgedReservations);

                ManufacturingFacade::doneManufacturingOrder($record);
            });

            $record->refresh();

            $livewire->updateForm();

            Notification::make()
                ->success()
                ->title(__('manufacturing::filament/clusters/operations/actions/done.notification.success.title'))
                ->body(__('manufacturing::filament/clusters/operations/actions/done.notification.success.body'))
                ->send();
        } catch (Throwable $e) {
            $record->refresh();

            Notification::make()
                ->danger()
                ->body($e->getMessage())
                ->send();

            $this->halt(shouldRollBackDatabaseTransaction: true);
        }
    }

    public function setQuantities(Order $record, Component $livewire)
    {
        $dialog = collect($livewire->mountedActions ?? [])->firstWhere('name', $this->getName());

        $this->executeDone($record, $livewire, $this->acknowledgedReservations($dialog['data'] ?? []), useExpectedQuantities: true);
    }

    /**
     * @param  array<string, float>  $acknowledged
     */
    private function assertReservationsAcknowledged(Order $record, array $acknowledged): void
    {
        $conflicts = $record->getUnacknowledgedReservationConflicts($acknowledged);

        if ($conflicts !== []) {
            throw new Exception(__('manufacturing::system.order.reserved-components-changed', [
                'components' => $record->describeReservationConflicts($conflicts),
            ]));
        }
    }

    private function consumeExpectedQuantities(Order $record): void
    {
        $consumptionWarningLines = $record->getConsumptionIssues();

        foreach ($consumptionWarningLines as [, $product, $consumed, $toConsume]) {
            $rawMaterialMoves = $record->rawMaterialMoves->filter(fn ($move) => $move->product_id === $product->id);

            foreach ($rawMaterialMoves as $move) {
                $qtyExpected = $product->uom->computeQuantity($toConsume, $move->uom);

                $values = ['is_picked' => true];

                if (float_compare($qtyExpected, $move->quantity, precisionRounding: $move->uom->rounding) !== 0) {
                    $values['quantity'] = $qtyExpected;
                }

                $move->update($values);
            }
        }
    }
}
