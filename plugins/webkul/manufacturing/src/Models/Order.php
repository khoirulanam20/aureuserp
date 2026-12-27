<?php

namespace Webkul\Manufacturing\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Webkul\Chatter\Traits\HasChatter;
use Webkul\Chatter\Traits\HasLogActivity;
use Webkul\Field\Traits\HasCustomFields;
use Webkul\Inventory\Enums\LocationType;
use Webkul\Inventory\Enums\ManufactureStep;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Enums\OperationState;
use Webkul\Inventory\Enums\ProcureMethod;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Facades\Inventory as InventoryFacade;
use Webkul\Inventory\Models\Location;
use Webkul\Inventory\Models\Operation;
use Webkul\Inventory\Models\OperationType;
use Webkul\Inventory\Models\OrderPoint;
use Webkul\Inventory\Models\ProductQuantity;
use Webkul\Manufacturing\Database\Factories\OrderFactory;
use Webkul\Manufacturing\Enums\BillOfMaterialConsumption;
use Webkul\Manufacturing\Enums\BillOfMaterialReadyToProduce;
use Webkul\Manufacturing\Enums\ManufacturingOrderPriority;
use Webkul\Manufacturing\Enums\ManufacturingOrderReservationState;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Enums\WorkOrderProductionAvailability;
use Webkul\Manufacturing\Enums\WorkOrderState;
use Webkul\Manufacturing\Facades\Manufacturing as ManufacturingFacade;
use Webkul\Manufacturing\Services\LotNumberService;
use Webkul\Manufacturing\Settings\OperationSettings;
use Webkul\Product\Enums\ProductType;
use Webkul\Sale\Models\Order as SaleOrder;
use Webkul\Security\Models\User;
use Webkul\Security\Support\OwnerSource;
use Webkul\Security\Traits\HasOwnershipScope;
use Webkul\Support\Enums\UOMType;
use Webkul\Support\Models\Company;
use Webkul\Support\Models\UOM;
use Webkul\Support\Services\SequenceService;
use Webkul\Support\Traits\BelongsToCompany;
use Webkul\Support\Traits\HasApprovalSteps;

class Order extends Model
{
    use BelongsToCompany, HasApprovalSteps, HasChatter, HasCustomFields, HasFactory, HasLogActivity, HasOwnershipScope;

    protected $table = 'manufacturing_orders';

    protected $fillable = [
        'name',
        'reference',
        'priority',
        'origin',
        'state',
        'reservation_state',
        'consumption',
        'quantity',
        'quantity_producing',
        'product_uom_qty',
        'is_planned',
        'is_locked',
        'deadline_at',
        'started_at',
        'finished_at',
        'production_location_id',
        'procurement_group_id',
        'product_id',
        'uom_id',
        'producing_lot_id',
        'operation_type_id',
        'source_location_id',
        'destination_location_id',
        'final_location_id',
        'bill_of_material_id',
        'assigned_user_id',
        'company_id',
        'order_point_id',
        'sale_order_id',
        'creator_id',
    ];

    protected $casts = [
        'priority'                 => ManufacturingOrderPriority::class,
        'state'                    => ManufacturingOrderState::class,
        'reservation_state'        => ManufacturingOrderReservationState::class,
        'consumption'              => BillOfMaterialConsumption::class,
        'is_planned'               => 'boolean',
        'is_locked'                => 'boolean',
        'quantity'                 => 'decimal:4',
        'quantity_producing'       => 'decimal:4',
        'product_uom_qty'          => 'decimal:4',
        'deadline_at'              => 'datetime',
        'started_at'               => 'datetime',
        'finished_at'              => 'datetime',
        'milling_approved_at'      => 'datetime',
        'raw_material_approved_at' => 'datetime',
    ];

    /**
     * Weighing approval slots, in the order they are shown.
     */
    public const WEIGHING_APPROVAL_SLOTS = ['raw_material', 'milling'];

    public function ownershipSources(): array
    {
        return [
            OwnerSource::column('creator_id'),
            OwnerSource::column('assigned_user_id'),
        ];
    }

    public function getModelTitle(): string
    {
        return __('manufacturing::models/order.title');
    }

    public function getChatterResponsibles(): array
    {
        return ['assignedUser'];
    }

    protected function getLogAttributeLabels(): array
    {
        return [
            'quantity_producing' => __('manufacturing::models/order.log-attributes.product-qty'),
            'state'              => __('manufacturing::models/order.log-attributes.state'),
            'reservation_state'  => __('manufacturing::models/order.log-attributes.reservation-state'),
            'assignedUser.name'  => __('manufacturing::models/order.log-attributes.assigned-user'),
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(UOM::class)->withTrashed();
    }

    public function producingLot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'producing_lot_id');
    }

    public function operationType(): BelongsTo
    {
        return $this->belongsTo(OperationType::class, 'operation_type_id')->withTrashed();
    }

    public function sourceLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'source_location_id')->withTrashed();
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id')->withTrashed();
    }

    public function finalLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'final_location_id')->withTrashed();
    }

    public function productionLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'production_location_id')->withTrashed();
    }

    public function billOfMaterial(): BelongsTo
    {
        return $this->belongsTo(BillOfMaterial::class, 'bill_of_material_id')->withTrashed();
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function orderPoint(): BelongsTo
    {
        return $this->belongsTo(OrderPoint::class, 'order_point_id')->withTrashed();
    }

    public function procurementGroup(): BelongsTo
    {
        return $this->belongsTo(ProcurementGroup::class, 'procurement_group_id');
    }

    public function saleOrder(): BelongsTo
    {
        return $this->belongsTo(SaleOrder::class, 'sale_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function millingApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'milling_approved_by');
    }

    public function rawMaterialApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raw_material_approved_by');
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'manufacturing_order_id');
    }

    public function rawMaterialMoves(): HasMany
    {
        return $this->hasMany(Move::class, 'raw_material_order_id');
    }

    public function finishedMoves(): HasMany
    {
        return $this->hasMany(Move::class, 'order_id');
    }

    public function moveDestinations(): HasMany
    {
        return $this->hasMany(Move::class, 'created_order_id');
    }

    public function unbuildOrders(): HasMany
    {
        return $this->hasMany(UnbuildOrder::class, 'manufacturing_order_id');
    }

    public function inventoryOperations(): HasManyThrough
    {
        return $this->hasManyThrough(
            Operation::class,
            ProcurementGroup::class,
            'id',
            'procurement_group_id',
            'procurement_group_id',
            'id'
        );
    }

    public function computeInventoryOperations()
    {
        $operations = Operation::where('procurement_group_id', $this->procurement_group_id)
            ->whereNotNull('procurement_group_id')
            ->get();

        $operations = $operations->merge(
            $this->rawMaterialMoves->flatMap->moveOrigins->pluck('operation')->filter()->unique('id')
        );

        return [
            $operations,
            $operations->count(),
        ];
    }

    public function getInventoryOperationsAttribute()
    {
        $operations = Operation::where('procurement_group_id', $this->procurement_group_id)
            ->whereNotNull('procurement_group_id')
            ->get();

        $operations = $operations->merge(
            $this->rawMaterialMoves->flatMap->moveOrigins->pluck('operation')->filter()->unique('id')
        );

        [$operations] = $this->computeInventoryOperations();

        return $operations;
    }

    public function getDeliveryCountAttribute()
    {
        [, $deliveryCount] = $this->computeInventoryOperations();

        return $deliveryCount;
    }

    /**
     * Components the bill of material expects for this order against the components consumed, in percent.
     * Both sides are in the reference unit of their category, so a gram and a ton can be added up.
     */
    public function getConsumptionEfficiencyAttribute(): ?float
    {
        if ((float) $this->billOfMaterial?->quantity <= 0 || $this->billOfMaterial->lines->isEmpty()) {
            return null;
        }

        $actual = $this->rawMaterialMoves->sum(fn ($move) => (float) $move->quantity / ((float) $move->uom?->factor ?: 1));

        if ($actual <= 0) {
            return null;
        }

        $expectedMoves = collect($this->getMovesRawValues());

        $uoms = UOM::withTrashed()->findMany($expectedMoves->pluck('uom_id')->unique())->keyBy('id');

        $expected = $expectedMoves->sum(fn (array $move) => (float) $move['product_uom_qty'] / ((float) $uoms->get($move['uom_id'])?->factor ?: 1));

        return round(($expected / $actual) * 100, 2);
    }

    public function getQuantityProducedAttribute()
    {
        $doneMoves = $this->finishedMoves()
            ->get()
            ->filter(
                fn ($move) => $move->state !== MoveState::CANCELED
                    && $move->product_id === $this->product_id
            );

        return $doneMoves
            ->filter(fn ($move) => $move->is_picked)
            ->sum('quantity');
    }

    public function getMoveByproductsAttribute()
    {
        return $this->finishedMoves
            ->filter(fn ($move) => $move->product_id !== $this->product_id);
    }

    public function getComponentsAvailabilityStateAttribute()
    {
        [$componentAvailabilityState] = $this->getComponentsAvailability();

        return $componentAvailabilityState;
    }

    public function getComponentsAvailabilityAttribute()
    {
        [, $componentAvailability] = $this->getComponentsAvailability();

        return $componentAvailability;
    }

    public function getDocumentIterateKey(Move $move)
    {
        return $move->moveOrigins ? 'moveOrigins' : false;
    }

    public function shouldPostponeDateFinished($dateFinished): bool
    {
        return $dateFinished->equalTo($this->started_at);
    }

    public function getWarehouseAttribute()
    {
        return $this->sourceLocation?->warehouse;
    }

    public function getOrigin()
    {
        $origin = $this->name;

        if ($this->order_point_id && $this->origin) {
            $origin = str_replace(
                sprintf('%s - ', $this->orderPoint->name),
                '',
                $this->origin
            );

            $origin = sprintf('%s,%s', $origin, $this->name);
        }

        return $origin;
    }

    protected static function newFactory(): OrderFactory
    {
        return OrderFactory::new();
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $order): void {
            $authUser = Auth::user();

            $order->creator_id ??= $authUser?->id;

            $order->company_id ??= current_company_id();

            $order->computeState();

            $order->priority ??= ManufacturingOrderPriority::NORMAL;

            $order->consumption ??= BillOfMaterialConsumption::FLEXIBLE;

            $order->started_at ??= now();

            $order->computeSourceLocationId();

            $order->computeDestinationLocationId();

            $order->computeStartedAt();

            $order->computeFinishedAt();

            $order->computeDeadlineAt();

            $order->computeProductionLocationId();
        });

        static::created(function ($order) {
            if (! $order->procurement_group_id) {
                $order->procurement_group_id = $order->procurementGroup()->create([
                    'name' => $order->name,
                ])->id;
            }

            $order->update([
                'name' => $order->name,
            ]);
        });

        static::saving(function ($order) {
            $order->computeName();

            $order->computeProductUOMQty();

            if ($order->wasChanged('started_at')) {
                $order->computeIsPlanned();
            }

            if ($order->wasChanged(['company_id', 'started_at', 'is_planned', 'product_id'])) {
                $order->computeFinishedAt();
            }

            $order->computeDeadlineAt();
        });

        static::updated(function ($order) {
            if ($order->wasChanged(['product_id', 'bill_of_material_id', 'quantity', 'uom_id', 'destination_location_id', 'finished_at'])) {
                $order->computeFinishedMoves();
            }

            if ($order->wasChanged('state')) {
                $order->unsetRelation('rawMaterialMoves');

                $order->computeReservationState();

                $order->saveQuietly();

                if ($order->state === ManufacturingOrderState::CONFIRMED) {
                    $order->syncWorkOrdersAvailability();
                }
            }

            if ($order->wasChanged('quantity_producing')) {
                $order->setQuantityProducing();
            }
        });
    }

    public function computeName()
    {
        if (filled($this->name)) {
            return;
        }

        $this->name = SequenceService::next('manufacturing.order', $this->company_id, [
            'name'         => 'Manufacturing Order',
            'prefix'       => 'MO/',
            'initial_from' => static::withoutGlobalScopes(),
        ]);
    }

    public function computeProductUOMQty()
    {
        $this->product_uom_qty = $this->uom->computeQuantity($this->quantity, $this->billOfMaterial->uom ?? $this->product->uom);
    }

    public function computeSourceLocationId()
    {
        $this->source_location_id ??= $this->operationType->source_location_id;
    }

    public function computeDestinationLocationId()
    {
        $this->destination_location_id ??= $this->operationType->destination_location_id;
    }

    public function computeState(): void
    {
        if (! $this->state || ! $this->uom_id || ! $this->id) {
            $this->state = ManufacturingOrderState::DRAFT;

            return;
        }

        if (
            $this->state === ManufacturingOrderState::CANCEL
            || (
                $this->finishedMoves->isNotEmpty()
                && $this->finishedMoves->every(fn ($move) => $move->state === MoveState::CANCELED
                )
            )
        ) {
            $this->state = ManufacturingOrderState::CANCEL;

            return;
        }

        if (
            $this->state === ManufacturingOrderState::DONE ||
            (
                $this->rawMaterialMoves->isNotEmpty() &&
                $this->rawMaterialMoves->every(fn ($m) => in_array($m->state, [MoveState::CANCELED, MoveState::DONE])) &&
                $this->finishedMoves->every(fn ($m) => in_array($m->state, [MoveState::CANCELED, MoveState::DONE]))
            )
        ) {
            $this->state = ManufacturingOrderState::DONE;

            return;
        }

        if (
            $this->workOrders->isNotEmpty()
            && $this->workOrders->every(fn ($wo) => in_array($wo->state, [WorkOrderState::DONE, WorkOrderState::CANCEL]))
        ) {
            $this->state = ManufacturingOrderState::TO_CLOSE;

            return;
        }

        if (
            $this->workOrders->isEmpty()
            && float_compare($this->quantity_producing, $this->quantity, precisionRounding: $this->uom->rounding) >= 0
        ) {
            $this->state = ManufacturingOrderState::TO_CLOSE;

            return;
        }

        if ($this->workOrders->some(fn ($wo) => in_array($wo->state, [WorkOrderState::PROGRESS, WorkOrderState::DONE]))) {
            $this->state = ManufacturingOrderState::PROGRESS;

            return;
        }

        if (
            $this->uom_id &&
            ! float_is_zero($this->quantity_producing, precisionRounding: $this->uom->rounding)
        ) {
            $this->state = ManufacturingOrderState::PROGRESS;

            return;
        }

        if ($this->rawMaterialMoves->some(fn ($move) => $move->is_picked)) {
            $this->state = ManufacturingOrderState::PROGRESS;

            return;
        }
    }

    /**
     * Expected cost of the components and the operations, in the company currency.
     */
    public function estimatedCost(): float
    {
        return round(
            $this->rawMaterialMoves->sum(fn (Move $move): float => $move->estimatedCost())
                + $this->workOrders->sum(fn (WorkOrder $workOrder): float => $workOrder->estimatedCost()),
            2,
        );
    }

    protected function isApprovalEnabled(): bool
    {
        return settings(OperationSettings::class)->enable_order_approval;
    }

    protected function approvalLevels(): array
    {
        return settings(OperationSettings::class)->approval_levels;
    }

    protected function approvalAmount(): float
    {
        return $this->estimatedCost();
    }

    protected function isInApprovalState(): bool
    {
        return $this->state === ManufacturingOrderState::TO_APPROVE;
    }

    protected function confirmAfterApproval(): void
    {
        ManufacturingFacade::confirmApprovedManufacturingOrder($this);
    }

    protected function returnToDraftAfterRejection(): void
    {
        $this->update(['state' => ManufacturingOrderState::DRAFT]);
    }

    /**
     * Only a draft order can be deleted; once confirmed it owns work orders and stock moves and has to be cancelled instead.
     */
    public function isDeletable(): bool
    {
        return $this->state === ManufacturingOrderState::DRAFT;
    }

    /**
     * Push the order's reservation state down to its work orders so they can leave the waiting state.
     */
    public function syncWorkOrdersAvailability(): void
    {
        $availability = $this->reservation_state
            ? WorkOrderProductionAvailability::from($this->reservation_state->value)
            : null;

        $this->workOrders->each(function (WorkOrder $workOrder) use ($availability) {
            $workOrder->production_availability = $availability;

            $workOrder->save();
        });
    }

    public function computeReservationState(): void
    {
        if (in_array($this->state, [ManufacturingOrderState::DRAFT, ManufacturingOrderState::TO_APPROVE, ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL])) {
            $this->reservation_state = null;

            return;
        }

        $relevantMoveState = InventoryFacade::relevantMoveState(
            $this->rawMaterialMoves->filter(fn ($move) => ! $move->is_picked)
        );

        if ($relevantMoveState === MoveState::PARTIALLY_ASSIGNED) {
            if (
                $this->workOrders->pluck('operation_id')->filter()->isNotEmpty()
                && $this->billOfMaterial?->ready_to_produce === BillOfMaterialReadyToProduce::ASAP
            ) {
                $this->reservation_state = $this->getReadyToProduceState();
            } else {
                $this->reservation_state = ManufacturingOrderReservationState::CONFIRMED;
            }
        } elseif ($relevantMoveState !== MoveState::DRAFT) {
            $this->reservation_state = ManufacturingOrderReservationState::from($relevantMoveState->value);
        } else {
            $this->reservation_state = null;
        }
    }

    public function computeStartedAt()
    {
        return now();
    }

    public function computeDeadlineAt()
    {
        $deadline = $this->finishedMoves
            ->filter(fn ($move) => $move->deadline)
            ->min('deadline');

        $this->deadline_at = $deadline ?? $this->deadline_at;
    }

    public function computeFinishedAt()
    {
        if (! $this->started_at || $this->is_planned || $this->state === ManufacturingOrderState::DONE) {
            return;
        }

        $daysDelay = $this->billOfMaterial?->produce_delay ?? 0;

        $finishedAt = Carbon::parse($this->started_at)->addDays($daysDelay);

        if ($this->shouldPostponeDateFinished($finishedAt)) {
            $workOrderExpectedDuration = $this->workOrders->sum('expected_duration');

            $finishedAt = $finishedAt->addMinutes($workOrderExpectedDuration ?: 60);
        }

        $this->finished_at = $finishedAt;
    }

    public function computeProductionLocationId()
    {
        $this->production_location_id = Location::where('type', 'production')->where('company_id', $this->company_id)->first()?->id;
    }

    public function computeIsPlanned()
    {
        $this->is_planned = $this->workOrders->isNotEmpty()
            && $this->workOrders->some(fn ($workOrder) => $workOrder->started_at && $workOrder->finished_at);
    }

    public function computeFinishedMoves(): void
    {
        if ($this->state !== ManufacturingOrderState::DRAFT) {
            $updatedValues = [];

            if ($this->finished_at) {
                $updatedValues['date'] = $this->finished_at;
            }

            if ($this->deadline_at) {
                $updatedValues['deadline_at'] = $this->deadline_at;
            }

            if (! empty($updatedValues)) {
                $this->finishedMoves->each->update($updatedValues);
            }

            return;
        }

        $this->finishedMoves()->delete();

        if ($this->product_id) {
            $this->updateOrCreateMoveFinished();
        } else {
            $this->finishedMoves()
                ->whereNotNull('bom_line_id')
                ->delete();
        }
    }

    public function getReadyToProduceState()
    {
        $operations = $this->workOrders
            ->pluck('operation')
            ->filter()
            ->values();

        if ($operations->count() === 1) {
            $movesInFirstOperation = $this->rawMaterialMoves;
        } else {
            $firstOperation = $operations->first();

            $movesInFirstOperation = $this->rawMaterialMoves
                ->filter(fn ($move) => $move->mo_operation_id === $firstOperation->id);
        }

        $movesInFirstOperation = $movesInFirstOperation->filter(
            fn ($move) => $move->bom_line_id
                && ! $move->bomLine->skipBomLine(
                    $this->product
                )
        );

        if ($movesInFirstOperation->every(fn ($move) => $move->state === MoveState::ASSIGNED)) {
            return ManufacturingOrderReservationState::ASSIGNED;
        }

        return ManufacturingOrderReservationState::CONFIRMED;
    }

    public function getMoveFinishedValues(
        int $productId,
        float $productUomQty,
        int $productUomId,
        ?int $operationId = null,
        ?int $byproductId = null,
        float $costShare = 0
    ): array {
        $groupOrders = $this->procurementGroup?->orders ?? collect();

        $moveDestinationIds = $this->moveDestinations->pluck('id')->all();

        if ($groupOrders->count() > 1) {
            $additionalDestinationIds = $groupOrders->first()
                ->finishedMoves
                ->filter(fn ($move) => $move->product_id === $this->product_id)
                ->flatMap->moveDestinations
                ->pluck('id')
                ->all();

            $moveDestinationIds = array_unique(array_merge($moveDestinationIds, $additionalDestinationIds));
        }

        return [
            'product_id'              => $productId,
            'product_uom_qty'         => $productUomQty,
            'uom_id'                  => $productUomId,
            'operation_id'            => $operationId,
            'byproduct_id'            => $byproductId,
            'name'                    => 'New',
            'scheduled_at'            => $this->finished_at,
            'deadline'                => $this->deadline_at,
            'operation_type_id'       => $this->operation_type_id,
            'source_location_id'      => $this->production_location_id,
            'destination_location_id' => $this->destination_location_id,
            'company_id'              => $this->company_id,
            'order_id'                => $this->id,
            'warehouse_id'            => $this->destinationLocation->warehouse_id,
            'origin'                  => $this->product->name,
            'procurement_group_id'    => $this->procurementGroup?->id,
            'propagate_cancel'        => $this->propagate_cancel,
            'move_destination_ids'    => ! $byproductId ? $moveDestinationIds : [],
            'cost_share'              => $costShare,
        ];
    }

    public function getMovesFinishedValues(): array
    {
        $moves = [];

        $byproductProductIds = $this->billOfMaterial?->byproducts->pluck('product_id')->all() ?? [];

        if (in_array($this->product_id, $byproductProductIds)) {
            throw new \Exception(__('manufacturing::system.order.product-in-byproducts', [
                'product' => $this->product->name,
            ]));
        }

        $finishedMoveValues = $this->getMoveFinishedValues($this->product_id, $this->quantity, $this->uom_id);

        $finishedMoveValues['final_location_id'] = $this->final_location_id;

        $moves[] = $finishedMoveValues;

        foreach ($this->billOfMaterial?->byproducts ?? [] as $byproduct) {
            if ($byproduct->skipByproductLine($this->product)) {
                continue;
            }

            $productUomFactor = $this->uom->computeQuantity($this->quantity, $this->billOfMaterial->uom ?? $this->product->uom);

            $qty = $byproduct->quantity * ($productUomFactor / ($this->billOfMaterial->quantity ?? 1));

            $byproductMoveValues = $this->getMoveFinishedValues(
                $byproduct->product_id,
                $qty,
                $byproduct->uom_id,
                null,
                $byproduct->id,
                $byproduct->cost_share ?? 0
            );

            $byproductMoveValues['mo_operation_id'] = $byproduct->operation_id;

            $moves[] = $byproductMoveValues;
        }

        return $moves;
    }

    public function getMovesRawValues(): array
    {
        $moves = [];

        if (! $this->bill_of_material_id) {
            return $moves;
        }

        $factor = $this->product_uom_qty / $this->billOfMaterial->quantity;

        [, $lines] = $this->billOfMaterial->explode($this->product, $factor);

        foreach ($lines as [$bomLine, $lineData]) {
            if ($bomLine->product->type === ProductType::SERVICE) {
                continue;
            }

            $operationId = $bomLine->operation_id
                ?? ($lineData['parent_line'] ? $lineData['parent_line']->operation_id : null);

            $moves[] = $this->getMoveRawValues(
                $bomLine->product_id,
                $lineData['qty'],
                $bomLine->uom_id,
                $operationId,
                $bomLine->id,
                $bomLine->is_manual_consumption
            );
        }

        return $moves;
    }

    public function getMoveRawValues(
        int $productId,
        float $productUomQty,
        int $uomId,
        ?int $operationId = null,
        ?int $bomLineId = null,
        bool $manualConsumption = false
    ): array {
        return [
            'sort'                    => 10,
            'name'                    => 'New',
            'scheduled_at'            => $this->started_at,
            'deadline'                => $this->started_at,
            'bom_line_id'             => $bomLineId,
            'operation_type_id'       => $this->operation_type_id,
            'product_id'              => $productId,
            'product_uom_qty'         => $productUomQty,
            'uom_id'                  => $uomId,
            'source_location_id'      => $this->source_location_id,
            'destination_location_id' => $this->production_location_id,
            'raw_material_order_id'   => $this->id,
            'company_id'              => $this->company_id,
            'mo_operation_id'         => $operationId,
            'procure_method'          => ProcureMethod::MAKE_TO_STOCK,
            'origin'                  => $this->getOrigin(),
            'warehouse_id'            => $this->sourceLocation->warehouse_id,
            'procurement_group_id'    => $this->procurementGroup?->id,
            'propagate_cancel'        => $this->propagate_cancel,
            'manual_consumption'      => $manualConsumption,
        ];
    }

    public function updateOrCreateMoveFinished(): void
    {
        $movesFinishedValues = $this->getMovesFinishedValues();

        $movesByproductDict = $this->finishedMoves()->get()
            ->filter(fn ($move) => $move->byproduct_id)
            ->keyBy('byproduct_id');

        $moveFinished = $this->finishedMoves()->get()
            ->filter(fn ($move) => $move->product_id === $this->product_id)
            ->first();

        foreach ($movesFinishedValues as $moveFinishedValues) {
            if (isset($moveFinishedValues['byproduct_id']) && $movesByproductDict->has($moveFinishedValues['byproduct_id'])) {
                $movesByproductDict->get($moveFinishedValues['byproduct_id'])->update($moveFinishedValues);
            } elseif (isset($moveFinishedValues['product_id']) && $moveFinishedValues['product_id'] === $this->product_id && $moveFinished) {
                $moveFinished->update($moveFinishedValues);
            } else {
                $this->finishedMoves()->create($moveFinishedValues);
            }
        }

        $this->chainFinishedMovesToDestinations();
    }

    /**
     * Chain the finished product to the moves waiting for this order. Editing a draft order recreates
     * its finished moves, which drops the links and leaves the delivery waiting forever.
     */
    public function chainFinishedMovesToDestinations(): void
    {
        $destinationIds = $this->moveDestinations()
            ->where('product_id', $this->product_id)
            ->whereNotIn('state', [MoveState::DONE, MoveState::CANCELED])
            ->pluck('id');

        if ($destinationIds->isEmpty()) {
            return;
        }

        $this->finishedMoves()
            ->where('product_id', $this->product_id)
            ->whereNull('byproduct_id')
            ->where('state', '!=', MoveState::CANCELED)
            ->get()
            ->each(fn (Move $move) => $move->moveDestinations()->syncWithoutDetaching($destinationIds));
    }

    public function linkWorkOrdersAndMoves(): void
    {
        $workOrderPerOperation = $this->workOrders
            ->filter(fn ($workOrder) => $workOrder->operation_id)
            ->keyBy('operation_id');

        $workOrderBillOfMaterials = $this->workOrders
            ->pluck('operation.bill_of_material_id')
            ->unique()
            ->filter();

        $lastWorkOrderPerBom = [];

        $allowWorkOrderDependencies = $this->billOfMaterial?->allow_operation_dependencies;

        $workOrderOrder = fn ($workOrder) => [$workOrder->sort, $workOrder->id];

        if ($allowWorkOrderDependencies) {
            foreach ($this->workOrders->sortBy($workOrderOrder) as $workOrder) {
                if ($workOrder->operation) {
                    $blockedByIds = $workOrder->operation->blockedByOperations
                        ->filter(fn ($operationId) => $workOrderPerOperation->has($operationId))
                        ->map(fn ($operationId) => $workOrderPerOperation->get($operationId)->id)
                        ->all();

                    $workOrder->blockedByWorkOrders()->syncWithoutDetaching($blockedByIds);
                }

                if ($workOrder->dependentWorkOrders->isEmpty()) {
                    $bomId = $workOrder->operation?->bill_of_material_id;

                    $lastWorkOrderPerBom[$bomId] = $workOrder;
                }
            }
        } else {
            $previousWorkOrder = null;

            foreach ($this->workOrders->sortBy($workOrderOrder) as $workOrder) {
                if ($previousWorkOrder) {
                    $workOrder->blockedByWorkOrders()->syncWithoutDetaching([$previousWorkOrder->id]);

                    $previousWorkOrder->computeState();

                    $previousWorkOrder->save();
                }

                $previousWorkOrder = $workOrder;

                $bomId = $workOrder->operation?->bill_of_material_id;

                $lastWorkOrderPerBom[$bomId] = $workOrder;
            }
        }

        $allMoves = $this->rawMaterialMoves->merge($this->finishedMoves);

        foreach ($allMoves as $move) {
            if ($move->mo_operation_id) {
                $move->update([
                    'work_order_id' => $workOrderPerOperation->has($move->mo_operation_id)
                        ? $workOrderPerOperation->get($move->mo_operation_id)->id
                        : null,
                ]);
            } else {
                $bom = ($move->bomLine && $workOrderBillOfMaterials->contains($move->bomLine->bill_of_material_id))
                    ? $move->bomLine->bill_of_material_id
                    : $this->bill_of_material_id;

                $move->update([
                    'work_order_id' => isset($lastWorkOrderPerBom[$bom]) ? $lastWorkOrderPerBom[$bom]->id : null,
                ]);
            }
        }
    }

    public function setQuantities(): void
    {
        $missingLotIdProducts = '';

        if (in_array($this->product->tracking, [ProductTracking::LOT, ProductTracking::SERIAL]) && ! $this->producing_lot_id) {
            $this->generateLot();
        }

        if (
            $this->product->tracking === ProductTracking::SERIAL
            && float_compare($this->quantity_producing, 1, precisionRounding: $this->uom->rounding) === 1
        ) {
            $this->update(['quantity_producing' => 1]);
        } else {
            $this->update(['quantity_producing' => $this->quantity - $this->quantity_produced]);
        }

        $this->setQuantityProducing();

        foreach ($this->rawMaterialMoves as $move) {
            if (
                in_array($move->state, [MoveState::DONE, MoveState::CANCELED])
                || ! $move->product_uom_qty
            ) {
                continue;
            }

            if (
                $move->manual_consumption
                && in_array($move->product->tracking, [ProductTracking::LOT, ProductTracking::SERIAL])
                && (
                    ! $move->is_picked
                    || $move->lines->filter(fn ($line) => $line->quantity && $line->is_picked && ! $line->lot_id)->isNotEmpty()
                )
            ) {
                $missingLotIdProducts .= "\n  - {$move->product->name}";
            }
        }

        if ($missingLotIdProducts) {
            throw new \Exception(__('manufacturing::system.order.missing-lot-serial-number', [
                'missing_products' => $missingLotIdProducts,
            ]));
        }
    }

    public function setQuantityProducing(bool $pickManualConsumptionMoves = true): void
    {
        if ($this->product->tracking === ProductTracking::SERIAL) {
            $qtyProducingUom = $this->product->uom->computeQuantity($this->quantity_producing, $this->product->uom, roundingMethod: 'HALF_UP');

            if (
                $qtyProducingUom != 1
                && ! (
                    $qtyProducingUom == 0
                    && $this->getOriginal('quantity_producing') != $this->quantity_producing
                )
            ) {
                $this->update([
                    'quantity_producing' => $this->product->uom->computeQuantity(1, $this->uom, roundingMethod: 'HALF_UP'),
                ]);
            }
        }

        $isWaiting = $this->warehouse->manufacture_steps !== ManufactureStep::ONE_STEP
            && $this->inventoryOperations->some(
                fn ($operation) => $operation->operation_type_id === $this->warehouse->pbm_type_id
                    && ! in_array($operation->state, [OperationState::DONE, OperationState::CANCELED])
            );

        $rawMoves = $this->rawMaterialMoves()->get()->filter(fn ($move) => ! $isWaiting || $move->product->tracking === ProductTracking::QTY);

        $finishedMoves = $this->finishedMoves()->get()->filter(fn ($move) => $move->product_id !== $this->product_id);

        foreach ($rawMoves->merge($finishedMoves) as $move) {
            if ($move->is_picked && ($move->manual_consumption || $this->billOfMaterial?->uses_actual_quantity)) {
                continue;
            }

            if ($move->shouldBypassSetQtyProducing()) {
                continue;
            }

            $newQty = $move->quantityForOutput((float) $this->quantity_producing - (float) $this->quantity_produced);

            $move->distributeQuantityAcrossLines($newQty);

            if (! $move->manual_consumption || $pickManualConsumptionMoves) {
                $move->update(['is_picked' => true]);
            }
        }
    }

    public function autoProductionChecks(): bool
    {
        $products = $this->rawMaterialMoves->pluck('product')
            ->merge($this->finishedMoves->pluck('product'))
            ->unique('id');

        return $products->every(fn ($product) => $product->tracking === ProductTracking::QTY)
            || $this->product_uom_qty == 1
            || (
                $this->product->tracking !== ProductTracking::SERIAL
                && in_array($this->reservation_state, [
                    ManufacturingOrderReservationState::ASSIGNED,
                    ManufacturingOrderReservationState::CONFIRMED,
                    ManufacturingOrderReservationState::WAITING,
                ])
            );
    }

    public function checkSnUniqueness(): void
    {
        if (
            $this->product->tracking === ProductTracking::SERIAL
            && $this->producing_lot_id
        ) {
            if ($this->isFinishedSnAlreadyProduced($this->producingLot)) {
                throw new \Exception(__('manufacturing::system.order.serial-number-already-produced', [
                    'product' => $this->product->name,
                ]));
            }
        }

        foreach ($this->finishedMoves as $move) {
            if (
                $move->product->tracking !== ProductTracking::SERIAL
                || $move->product_id === $this->product_id
            ) {
                continue;
            }

            foreach ($move->lines as $moveLine) {
                if (float_is_zero($moveLine->quantity, precisionRounding: $moveLine->uom->rounding)) {
                    continue;
                }

                if ($this->isFinishedSnAlreadyProduced($moveLine->lot, excludedSml: $moveLine)) {
                    throw new \Exception(__('manufacturing::system.order.byproduct-serial-number-already-produced', [
                        'number'  => $moveLine->lot->name,
                        'product' => $moveLine->product->name,
                    ]));
                }
            }
        }

        $consumedSnIds = [];

        $snErrorMsg = [];

        foreach ($this->rawMaterialMoves as $move) {
            if (
                $move->product->tracking !== ProductTracking::SERIAL
                || ! $move->is_picked
            ) {
                continue;
            }

            foreach ($move->lines as $moveLine) {
                if (
                    ! $moveLine->is_picked
                    || float_is_zero($moveLine->quantity, precisionRounding: $moveLine->uom->rounding)
                    || ! $moveLine->lot_id
                ) {
                    continue;
                }

                $smlSn = $moveLine->lot;

                $message = __('manufacturing::system.order.component-serial-number-consumed', [
                    'number'    => $smlSn->name,
                    'component' => $moveLine->product->name,
                ]);

                $consumedSnIds[] = $smlSn->id;

                $snErrorMsg[$smlSn->id] = $message;

                $coProdMoveLines = $this->rawMaterialMoves->flatMap->lines;

                $duplicates = $coProdMoveLines
                    ->filter(fn ($moveLine) => $moveLine->quantity && $moveLine->lot_id === $smlSn->id)
                    ->filter(fn ($moveLine) => $moveLine->id !== $moveLine->id);

                if ($duplicates->isNotEmpty()) {
                    throw new \Exception($message);
                }
            }
        }

        if (empty($consumedSnIds)) {
            return;
        }

        $consumedSmlGroups = MoveLine::whereIn('lot_id', $consumedSnIds)
            ->where('quantity', 1)
            ->where('state', MoveState::DONE)
            ->whereHas('destinationLocation', fn ($q) => $q->where('type', LocationType::PRODUCTION))
            ->whereNotNull('order_id')
            ->groupBy('lot_id')
            ->selectRaw('lot_id, SUM(quantity) as total')
            ->pluck('total', 'lot_id')
            ->all();

        $problematicSnIds = array_keys($consumedSmlGroups);

        if (empty($problematicSnIds)) {
            return;
        }

        $cancelledSmlGroups = MoveLine::whereIn('lot_id', $problematicSnIds)
            ->where('quantity', 1)
            ->where('state', MoveState::DONE)
            ->whereHas('sourceLocation', fn ($q) => $q->where('type', LocationType::PRODUCTION))
            ->whereDoesntHave('move.order')
            ->groupBy('lot_id')
            ->selectRaw('lot_id, SUM(quantity) as total')
            ->pluck('total', 'lot_id')
            ->all();

        foreach ($problematicSnIds as $snId) {
            $consumedQty = $consumedSmlGroups[$snId];

            $cancelledQty = $cancelledSmlGroups[$snId] ?? 0.0;

            if ($consumedQty - $cancelledQty > 0) {
                throw new \Exception($snErrorMsg[$snId]);
            }
        }
    }

    public function generateLot()
    {
        $componentLotName = $this->billOfMaterial?->uses_actual_quantity ? $this->componentLotName() : null;

        $this->update([
            'producing_lot_id' => $componentLotName
                ? $this->lotNamedFor($componentLotName, $this->product_id)->id
                : Lot::create([
                    'product_id' => $this->product_id,
                    'company_id' => $this->company_id,
                    'name'       => LotNumberService::next($this->company, $this->product),
                ])->id,
        ]);

        if ($this->product->tracking === ProductTracking::SERIAL) {
            $this->setQuantityProducing();
        }
    }

    /**
     * The one lot consumed by this order's components; an actual-quantity order is one lot.
     */
    public function componentLotName(): ?string
    {
        $lotNames = $this->rawMaterialMoves()
            ->with('lines.lot')
            ->get()
            ->flatMap->lines
            ->pluck('lot.name')
            ->filter()
            ->unique()
            ->values();

        if ($lotNames->count() > 1) {
            throw new \Exception(__('manufacturing::system.order.multiple-component-lots', [
                'lots' => $lotNames->implode(', '),
            ]));
        }

        return $lotNames->first();
    }

    /**
     * Lots belong to one product, so each output product carries its own lot under the same name.
     */
    public function lotNamedFor(string $name, int $productId): Lot
    {
        return Lot::query()->firstOrCreate([
            'name'       => $name,
            'product_id' => $productId,
            'company_id' => $this->company_id,
        ]);
    }

    /**
     * The actual-quantity order that produced the lot this order consumes, e.g. the milling order behind a briquette order.
     */
    public function upstreamActualOrder(): ?self
    {
        $lotIds = $this->rawMaterialMoves()
            ->with('lines')
            ->get()
            ->flatMap->lines
            ->pluck('lot_id')
            ->filter()
            ->unique();

        if ($lotIds->isEmpty()) {
            return null;
        }

        return static::query()
            ->whereKeyNot($this->getKey())
            ->whereIn('producing_lot_id', $lotIds->all())
            ->where('state', '!=', ManufacturingOrderState::CANCEL)
            ->whereHas('billOfMaterial', fn ($query) => $query->where('uses_actual_quantity', true))
            ->first();
    }

    /**
     * Loss from the upstream order's raw input down to this order's output, for the part of the lot this order consumes.
     * The rest of the lot belongs to other orders or is still in stock, so it is not a loss of this order.
     *
     * ponytail: one level upstream and one UoM (kg); walk further up or convert UoMs if longer chains appear.
     *
     * @return array{lot: ?string, input: float, loss: float, percent: float}|null
     */
    public function totalLoss(): ?array
    {
        if (! $this->billOfMaterial?->uses_actual_quantity || ! $upstream = $this->upstreamActualOrder()) {
            return null;
        }

        $upstreamOutput = (float) $upstream->quantity;

        if ($upstreamOutput <= 0) {
            return null;
        }

        $consumed = (float) $this->rawMaterialMoves()
            ->whereHas('lines', fn ($query) => $query->where('lot_id', $upstream->producing_lot_id))
            ->sum('product_uom_qty');

        $input = (float) $upstream->rawMaterialMoves()->sum('quantity') * $consumed / $upstreamOutput;

        if ($input <= 0) {
            return null;
        }

        $loss = $input - (float) $this->quantity;

        return [
            'lot'     => $upstream->producingLot?->name,
            'input'   => $input,
            'loss'    => $loss,
            'percent' => $loss / $input * 100,
        ];
    }

    /**
     * Warning text when the total loss is above the configured limit, otherwise null.
     */
    public function totalLossWarning(): ?string
    {
        $totalLoss = $this->totalLoss();

        $limit = (float) settings(OperationSettings::class)->max_total_loss_percent;

        if (! $totalLoss || round($totalLoss['percent'], 2) <= $limit) {
            return null;
        }

        $componentQuantity = (float) $this->rawMaterialMoves()->sum('product_uom_qty');

        return __('manufacturing::system.order.total-loss-warning', [
            'lot'          => $totalLoss['lot'] ?? '—',
            'process_loss' => static::formatLoss($componentQuantity - (float) $this->quantity, $componentQuantity),
            'total_loss'   => static::formatLoss($totalLoss['loss'], $totalLoss['input']),
            'limit'        => Number::format($limit, maxPrecision: 2),
        ]);
    }

    public function logTotalLossWarning(): void
    {
        if ($warning = $this->totalLossWarning()) {
            $this->addMessage(['type' => 'note', 'body' => $warning]);
        }
    }

    public function needsWeighingApproval(): bool
    {
        return $this->exists
            && $this->state !== ManufacturingOrderState::CANCEL
            && (bool) $this->billOfMaterial?->uses_actual_quantity;
    }

    public function isWeighingApproved(): bool
    {
        return filled($this->milling_approved_by) && filled($this->raw_material_approved_by);
    }

    public function weighingApprover(string $slot): ?User
    {
        return $slot === 'milling' ? $this->millingApprover : $this->rawMaterialApprover;
    }

    /**
     * One person signs one slot only, so the two approvals stay two people.
     */
    public function canApproveWeighing(string $slot, ?User $user): bool
    {
        $otherSlot = $slot === 'milling' ? 'raw_material' : 'milling';

        return $user
            && $this->needsWeighingApproval()
            && blank($this->{"{$slot}_approved_by"})
            && (int) $this->{"{$otherSlot}_approved_by"} !== $user->id
            && $user->can($slot === 'milling' ? 'approveWeighingMilling' : 'approveWeighingRawMaterial', static::class);
    }

    public function canRevokeWeighing(string $slot, ?User $user): bool
    {
        return $user && (int) $this->{"{$slot}_approved_by"} === $user->id;
    }

    public function approveWeighing(string $slot, User $user): void
    {
        $this->forceFill(["{$slot}_approved_by" => $user->id, "{$slot}_approved_at" => now()])->save();

        $this->addMessage(['type' => 'note', 'body' => __('manufacturing::system.order.weighing-approved', [
            'role' => __("manufacturing::system.order.weighing-slots.{$slot}"),
        ])]);
    }

    public function revokeWeighing(string $slot): void
    {
        $this->forceFill(["{$slot}_approved_by" => null, "{$slot}_approved_at" => null])->save();

        $this->addMessage(['type' => 'note', 'body' => __('manufacturing::system.order.weighing-revoked', [
            'role' => __("manufacturing::system.order.weighing-slots.{$slot}"),
        ])]);
    }

    /**
     * Clears both approvals because the weighed numbers changed. Adjust Output (ERP-61) calls this too.
     */
    public function resetWeighingApproval(): void
    {
        if (blank($this->milling_approved_by) && blank($this->raw_material_approved_by)) {
            return;
        }

        $this->forceFill([
            'milling_approved_by'      => null,
            'milling_approved_at'      => null,
            'raw_material_approved_by' => null,
            'raw_material_approved_at' => null,
        ])->save();

        $this->addMessage(['type' => 'note', 'body' => __('manufacturing::system.order.weighing-reset')]);
    }

    /**
     * The weighed numbers an approval signs: milled quantity, components consumed and by-products produced.
     *
     * @return array{quantity: float, components: array<int, float>, byproducts: array<int, float>}
     */
    public function weighingSnapshot(): array
    {
        return [
            'quantity'   => (float) $this->quantity,
            'components' => $this->rawMaterialMoves()->pluck('product_uom_qty', 'id')->map(fn ($quantity): float => (float) $quantity)->all(),
            'byproducts' => $this->finishedMoves()->whereNotNull('byproduct_id')->pluck('product_uom_qty', 'byproduct_id')->map(fn ($quantity): float => (float) $quantity)->all(),
        ];
    }

    public static function formatLoss(float $loss, float $base): string
    {
        $percent = $base > 0 ? $loss / $base * 100 : 0;

        return Number::format($loss, maxPrecision: 4).' kg ('.Number::format($percent, maxPrecision: 2).'%)';
    }

    /**
     * Store weighed by-product quantities on a draft actual-quantity order.
     *
     * @param  array<array-key, array{byproduct_id: int|string, to_produce: float|string}>  $rows
     */
    public function applyActualByproductQuantities(array $rows): void
    {
        if ($this->state !== ManufacturingOrderState::DRAFT || ! $this->billOfMaterial?->uses_actual_quantity) {
            return;
        }

        $quantities = collect($rows)->pluck('to_produce', 'byproduct_id')->reject(fn ($quantity): bool => $quantity === null);

        $this->finishedMoves()
            ->whereIn('byproduct_id', $quantities->keys()->all())
            ->get()
            ->each(fn (Move $move) => $move->update([
                'product_uom_qty' => (float) $quantities->get($move->byproduct_id),
            ]));
    }

    /**
     * Components consumed in another quantity than expected: the typed quantity on an actual-quantity order, the BoM ratio otherwise.
     */
    public function getConsumptionIssues(): array
    {
        $issues = [];

        if (
            $this->consumption === BillOfMaterialConsumption::FLEXIBLE
            || ! $this->bill_of_material_id
            || $this->billOfMaterial?->lines->isEmpty()
        ) {
            return $issues;
        }

        $expectedMoveValues = $this->billOfMaterial->uses_actual_quantity
            ? $this->rawMaterialMoves
            : $this->getMovesRawValues();

        $ratio = $this->billOfMaterial->uses_actual_quantity ? 1 : $this->quantity_producing / $this->quantity;

        $expectedQtyByProduct = [];

        foreach ($expectedMoveValues as $moveValues) {
            $moveProduct = Product::withTrashed()->find($moveValues['product_id']);

            $moveUom = UOM::withTrashed()->find($moveValues['uom_id']);

            $moveProductQty = $moveUom->computeQuantity($moveValues['product_uom_qty'], $moveProduct->uom);

            $productId = $moveProduct->id;

            $expectedQtyByProduct[$productId] = ($expectedQtyByProduct[$productId] ?? 0.0)
                + $moveProductQty * $ratio;
        }

        $doneQtyByProduct = [];

        foreach ($this->rawMaterialMoves as $move) {
            $quantity = $move->uom->computeQuantity($move->pickedQuantity(), $move->product->uom);

            $rounding = $move->product->uom->rounding;

            $productId = $move->product_id;

            if (
                ! isset($expectedQtyByProduct[$productId])
                && $move->is_picked
                && ! float_is_zero($quantity, precisionRounding: $rounding)
            ) {
                $issues[] = [$this, $move->product, $quantity, 0.0];

                continue;
            }

            $doneQtyByProduct[$productId] = ($doneQtyByProduct[$productId] ?? 0.0)
                + ($move->is_picked ? $quantity : 0.0);
        }

        foreach ($expectedQtyByProduct as $productId => $qtyToConsume) {
            $product = Product::withTrashed()->find($productId);

            $quantity = $doneQtyByProduct[$productId] ?? 0.0;

            if (float_compare($qtyToConsume, $quantity, precisionRounding: $product->uom->rounding) !== 0) {
                $issues[] = [$this, $product, $quantity, $qtyToConsume];
            }
        }

        return $issues;
    }

    /**
     * Components whose picked quantity would push the on hand stock of their source location below zero.
     * Quantities are in the product UoM.
     *
     * @return array<int, array{product: Product, required: float, available: float}>
     */
    public function getComponentShortages(): array
    {
        $shortages = [];

        foreach ($this->pickedComponentLines()->groupBy(fn (MoveLine $line) => "{$line->product_id}-{$line->source_location_id}-{$line->package_id}") as $lines) {
            $line = $lines->first();

            $product = $line->move->product;

            $stocks = ProductQuantity::query()
                ->where('product_id', $product->id)
                ->where('location_id', $line->source_location_id)
                ->where('package_id', $line->package_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($this->isShortOfStock($lines, $stocks, $product->uom->rounding)) {
                $shortages[] = [
                    'product'   => $product,
                    'required'  => (float) $lines->sum('uom_qty'),
                    'available' => (float) $stocks->sum('quantity'),
                ];
            }
        }

        return $shortages;
    }

    protected function pickedComponentLines(): Collection
    {
        return $this->rawMaterialMoves()
            ->with(['sourceLocation', 'product.uom', 'operationType', 'lines'])
            ->get()
            ->filter(fn (Move $move) => $move->is_picked
                && ! in_array($move->state, [MoveState::DONE, MoveState::CANCELED]))
            ->flatMap(fn (Move $move) => $move->lines
                ->filter(fn (MoveLine $line) => $line->is_picked)
                ->each(fn (MoveLine $line) => $line->setRelation('move', $move)))
            ->reject(fn (MoveLine $line) => $line->move->bypassesReservation($line->sourceLocation));
    }

    /**
     * Picked components that would come out of stock reserved for other documents, one row per document that loses its share.
     * Quantities are in the product UoM.
     *
     * @return array<int, array{key: string, component: string, uom: string, quantity: float, document: string}>
     */
    public function getReservationConflicts(): array
    {
        $ownLineIds = MoveLine::query()
            ->whereIn('move_id', $this->rawMaterialMoves()->pluck('id'))
            ->pluck('id');

        $conflicts = [];

        foreach ($this->pickedComponentLines()->groupBy(fn (MoveLine $line) => "{$line->product_id}-{$line->source_location_id}-{$line->package_id}-{$line->lot_id}") as $lines) {
            $line = $lines->first();

            $product = $line->move->product;

            $competing = $line->competingReservations($line->product_id, $line->source_location_id, $line->lot_id, $line->package_id, $ownLineIds);

            if ($competing->isEmpty()) {
                continue;
            }

            $onHand = (float) ProductQuantity::query()
                ->where('product_id', $line->product_id)
                ->where('location_id', $line->source_location_id)
                ->where('package_id', $line->package_id)
                ->where('lot_id', $line->lot_id)
                ->sum('quantity');

            $taken = min((float) $lines->sum('uom_qty'), $onHand) - max($onHand - (float) $competing->sum('uom_qty'), 0);

            $documents = $this->reservationOwnerNames($competing);

            foreach ($competing->sortBy('is_picked') as $reservation) {
                if (float_compare($taken, 0, precisionRounding: $product->uom->rounding) <= 0) {
                    break;
                }

                $quantity = min($taken, (float) $reservation->uom_qty);

                $taken -= $quantity;

                $document = $documents[$reservation->id];

                $key = "{$line->product_id}-{$line->lot_id}-{$document}";

                $conflicts[$key] = [
                    'key'       => $key,
                    'component' => $line->lot ? "{$product->name} ({$line->lot->name})" : $product->name,
                    'uom'       => $product->uom->name,
                    'quantity'  => ($conflicts[$key]['quantity'] ?? 0) + $quantity,
                    'document'  => $document,
                ];
            }
        }

        return array_values($conflicts);
    }

    /**
     * The names are read without ownership scopes, so the warning also names orders the user cannot open.
     *
     * @return array<int, string>
     */
    protected function reservationOwnerNames(Collection $reservations): array
    {
        $orderIds = Move::query()
            ->withoutGlobalScopes()
            ->whereKey($reservations->pluck('move_id')->unique()->all())
            ->pluck('raw_material_order_id', 'id');

        $orderNames = static::query()->withoutGlobalScopes()->whereKey($orderIds->filter()->unique()->all())->pluck('name', 'id');

        $operationNames = Operation::query()
            ->withoutGlobalScopes()
            ->whereKey($reservations->pluck('operation_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        return $reservations
            ->mapWithKeys(fn ($reservation) => [
                $reservation->id => $orderNames[$orderIds[$reservation->move_id] ?? null]
                    ?? $operationNames[$reservation->operation_id]
                    ?? $reservation->reference
                    ?? "#{$reservation->move_id}",
            ])
            ->all();
    }

    /**
     * Conflicts that take more than the user was shown.
     *
     * @param  array<string, float>  $acknowledged  Quantity shown per conflict key.
     * @return array<int, array{key: string, component: string, uom: string, quantity: float, document: string}>
     */
    public function getUnacknowledgedReservationConflicts(array $acknowledged): array
    {
        return array_values(array_filter(
            $this->getReservationConflicts(),
            fn (array $conflict): bool => float_compare($conflict['quantity'], (float) ($acknowledged[$conflict['key']] ?? 0), precisionDigits: 4) > 0
        ));
    }

    public function describeReservationConflicts(array $conflicts): string
    {
        return collect($conflicts)
            ->map(fn (array $conflict) => __('manufacturing::system.order.reserved-component-item', [
                'component' => $conflict['component'],
                'quantity'  => Number::format($conflict['quantity'], maxPrecision: 4),
                'uom'       => $conflict['uom'],
                'document'  => $conflict['document'],
            ]))
            ->implode(', ');
    }

    /**
     * A lot may only be topped up from stock without a lot that nobody reserved, as MoveLine does when it is consumed.
     */
    protected function isShortOfStock(Collection $lines, Collection $stocks, float $rounding): bool
    {
        $missing = fn (float $required, float $available): bool => float_compare($required, $available, precisionRounding: $rounding) > 0;

        $untracked = $stocks->whereNull('lot_id');

        $lotShortfall = $lines->whereNotNull('lot_id')
            ->groupBy('lot_id')
            ->sum(fn (Collection $lotLines, int $lotId) => max(
                $lotLines->sum('uom_qty') - $stocks->where('lot_id', $lotId)->sum('quantity'),
                0
            ));

        $freeUntracked = max($untracked->sum('quantity') - $untracked->sum('reserved_quantity'), 0);

        if ($missing($lotShortfall, $freeUntracked)) {
            return true;
        }

        $withoutLot = $lines->whereNull('lot_id');

        if ($withoutLot->isEmpty() || ! $missing($withoutLot->sum('uom_qty'), $untracked->sum('quantity'))) {
            return false;
        }

        $operationType = $withoutLot->first()->move->operationType;

        $lotIsRequired = $withoutLot->first()->move->product->tracking !== ProductTracking::QTY
            && (! $operationType || $operationType->use_create_lots || $operationType->use_existing_lots);

        return ! $lotIsRequired || $missing($lines->sum('uom_qty'), $stocks->sum('quantity'));
    }

    /**
     * Weighed output (main product plus by-products) may not exceed the components consumed.
     * Components not picked yet count with their weighed quantity, and every line is converted to one unit first.
     */
    public function assertOutputWithinInput(): void
    {
        if (
            ! $this->billOfMaterial?->uses_actual_quantity
            || float_is_zero($this->quantity_producing, precisionRounding: $this->uom->rounding)
        ) {
            return;
        }

        $commonUom = static::commonUom($this->uom);

        $total = fn (Collection $moves): float => (float) $moves
            ->reject(fn (Move $move) => $move->state === MoveState::CANCELED)
            ->sum(fn (Move $move) => static::toCommonUom((float) ($move->is_picked ? $move->quantity : $move->product_uom_qty), $move->uom, $commonUom));

        $input = $total($this->rawMaterialMoves()->with('uom')->get());

        $output = static::toCommonUom((float) $this->quantity_producing, $this->uom, $commonUom)
            + $total($this->finishedMoves()->whereNotNull('byproduct_id')->with('uom')->get());

        if (round($output - $input, 4) <= 0) {
            return;
        }

        throw ValidationException::withMessages([
            'data.quantity_producing' => static::outputExceedsInputMessage($output, $input, $commonUom),
        ]);
    }

    /**
     * The reference unit of the category, e.g. kg for a weight: the unit quantities in mixed units are compared in.
     */
    public static function commonUom(?UOM $uom): ?UOM
    {
        if (! $uom || $uom->type === UOMType::REFERENCE) {
            return $uom;
        }

        return UOM::query()
            ->where('category_id', $uom->category_id)
            ->where('type', UOMType::REFERENCE)
            ->first() ?? $uom;
    }

    /**
     * A quantity in a unit of another category cannot be converted and is counted as it is.
     */
    public static function toCommonUom(float $quantity, ?UOM $uom, ?UOM $commonUom): float
    {
        return $uom && $commonUom
            ? (float) $uom->computeQuantity($quantity, $commonUom, round: false, raiseIfFailure: false)
            : $quantity;
    }

    public static function outputExceedsInputMessage(float $output, float $input, ?UOM $uom): string
    {
        $format = fn (float $quantity): string => trim(Number::format($quantity, maxPrecision: 4).' '.$uom?->name);

        return __('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.output-exceeds-input', [
            'output' => $format($output),
            'input'  => $format($input),
        ]);
    }

    public function assertComponentsInStock(): void
    {
        $shortages = $this->getComponentShortages();

        if ($shortages === []) {
            return;
        }

        throw new \Exception(__('manufacturing::system.order.insufficient-component-stock', [
            'components' => collect($shortages)
                ->map(fn (array $shortage) => __('manufacturing::system.order.insufficient-component-stock-item', [
                    'component' => $shortage['product']->name,
                    'required'  => Number::format($shortage['required'], maxPrecision: 4),
                    'available' => Number::format($shortage['available'], maxPrecision: 4),
                    'uom'       => $shortage['product']->uom->name,
                ]))
                ->implode(', '),
        ]));
    }

    public function getQuantityProducedIssues(): array
    {
        $quantityIssues = [];

        if (! float_is_zero($this->getQuantityToBackOrder(), precisionRounding: $this->uom->rounding)) {
            $quantityIssues[] = $this;
        }

        return $quantityIssues;
    }

    public function getQuantityToBackOrder(): float
    {
        return max($this->quantity - $this->quantity_producing, 0);
    }

    public function isFinishedSnAlreadyProduced(Lot $lot, ?MoveLine $excludedSml = null): bool
    {
        if (! $lot) {
            return false;
        }

        $coProdMoveLines = $this->finishedMoves->flatMap->lines;

        if ($excludedSml) {
            $coProdMoveLines = $coProdMoveLines->filter(fn ($moveLine) => $moveLine->id !== $excludedSml->id);
        }

        $duplicates = MoveLine::where('lot_id', $lot->id)
            ->where('quantity', 1)
            ->where('state', MoveState::DONE)
            ->whereHas('sourceLocation', fn ($q) => $q->where('type', LocationType::PRODUCTION))
            ->whereHas('move', fn ($q) => $q->whereNull('unbuild_order_id'))
            ->count();

        if ($duplicates) {
            $duplicatesUnbuild = MoveLine::where('lot_id', $lot->id)
                ->where('quantity', 1)
                ->where('state', MoveState::DONE)
                ->whereNull('order_id')
                ->whereHas('destinationLocation', fn ($q) => $q->where('type', LocationType::PRODUCTION))
                ->whereHas('move', fn ($q) => $q->whereNotNull('unbuild_order_id'))
                ->count();

            $removed = MoveLine::where('lot_id', $lot->id)
                ->where('state', MoveState::DONE)
                ->whereHas('sourceLocation', fn ($q) => $q->where('is_scrap', false))
                ->whereHas('destinationLocation', fn ($q) => $q->where('is_scrap', true))
                ->count();

            $unremoved = MoveLine::where('lot_id', $lot->id)
                ->where('state', MoveState::DONE)
                ->whereHas('sourceLocation', fn ($q) => $q->where('is_scrap', true))
                ->whereHas('destinationLocation', fn ($q) => $q->where('is_scrap', false))
                ->count();

            if (! (($duplicatesUnbuild || $removed) && $duplicates - $duplicatesUnbuild - $removed + $unremoved === 0)) {
                return true;
            }
        }

        $duplicates = $coProdMoveLines->filter(fn ($moveLine) => $moveLine->quantity && $moveLine->lot_id === $lot->id);

        return $duplicates->isNotEmpty();
    }

    public function getComponentsAvailability(): array
    {
        $componentsAvailabilityState = null;

        $componentsAvailability = null;

        if (in_array($this->state, [ManufacturingOrderState::CANCEL, ManufacturingOrderState::DONE, ManufacturingOrderState::DRAFT, ManufacturingOrderState::TO_APPROVE])) {
            return [
                $componentsAvailabilityState,
                $componentsAvailability,
            ];
        }

        $componentsAvailabilityState = 'available';

        $componentsAvailability = __('manufacturing::system.order.components-availability.available');

        $hasUnavailable = $this->rawMaterialMoves->some(function ($move) {
            $threshold = $move->state === MoveState::DRAFT ? 0 : $move->product_qty;

            return float_compare($move->forecast_availability, $threshold, precisionRounding: $move->product->uom->rounding) === -1;
        });

        if ($hasUnavailable) {
            $componentsAvailabilityState = 'unavailable';

            $componentsAvailability = __('manufacturing::system.order.components-availability.not-available');

            return [
                $componentsAvailabilityState,
                $componentsAvailability,
            ];
        }

        $forecastDate = $this->rawMaterialMoves
            ->filter(fn ($move) => $move->forecast_expected_date)
            ->max(fn ($move) => $move->forecast_expected_date);

        if ($forecastDate) {
            if ($this->started_at) {
                $componentsAvailabilityState = Carbon::parse($forecastDate)->gt(Carbon::parse($this->started_at))
                    ? 'late'
                    : 'expected';
            }

            $componentsAvailability = __('manufacturing::system.order.components-availability.expected', [
                'date' => Carbon::parse($forecastDate)->format('Y-m-d'),
            ]);
        }

        return [
            $componentsAvailabilityState,
            $componentsAvailability,
        ];
    }
}
