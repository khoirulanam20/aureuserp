<?php

namespace Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Schemas;

use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Support\View\Components\InputComponent\WrapperComponent\IconComponent;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;
use Illuminate\View\ComponentAttributeBag;
use Webkul\Field\Filament\Forms\Components\ProgressStepper as FormProgressStepper;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Models\Location;
use Webkul\Inventory\Models\OperationType;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Enums\WorkCenterWorkingState;
use Webkul\Manufacturing\Enums\WorkOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\WorkOrderResource;
use Webkul\Manufacturing\Models\BillOfMaterial;
use Webkul\Manufacturing\Models\BillOfMaterialByproduct;
use Webkul\Manufacturing\Models\BillOfMaterialLine;
use Webkul\Manufacturing\Models\Move;
use Webkul\Manufacturing\Models\Operation;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Models\Product;
use Webkul\Manufacturing\Models\WorkOrder;
use Webkul\Manufacturing\Services\SaleOrderManufacturer;
use Webkul\PluginManager\Package;
use Webkul\Product\Enums\ProductType;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource;
use Webkul\Purchase\Services\ProcurementPurchaser;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource;
use Webkul\Support\Filament\Forms\Components\Repeater;
use Webkul\Support\Filament\Forms\Components\Repeater\TableColumn as RepeaterTableColumn;
use Webkul\Support\Filament\Infolists\Components\RepeatableEntry;
use Webkul\Support\Filament\Infolists\Components\Repeater\TableColumn as InfolistTableColumn;
use Webkul\Support\Models\Scopes\CompanyScope;
use Webkul\Support\Models\UOM;

class ManufacturingOrderForm
{
    public static function configure(Schema $schema, array $customFormFields = []): Schema
    {
        return $schema
            ->components([
                Callout::make('total_loss_warning')
                    ->heading(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.total-loss-warning.heading'))
                    ->description(fn (?Order $record): ?string => $record?->totalLossWarning())
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->color('warning')
                    ->visible(fn (?Order $record): bool => filled($record?->totalLossWarning())),

                FormProgressStepper::make('state')
                    ->hiddenLabel()
                    ->inline()
                    ->options(ManufacturingOrderState::options())
                    ->options(function (?Order $record, Get $get): array {
                        $options = ManufacturingOrderState::options();
                        $currentState = $get('state');

                        if ($currentState && ! $currentState instanceof ManufacturingOrderState) {
                            $currentState = ManufacturingOrderState::from($currentState);
                        }

                        $currentState ??= $record?->state;

                        if (! $record) {
                            unset(
                                $options[ManufacturingOrderState::TO_APPROVE->value],
                                $options[ManufacturingOrderState::PROGRESS->value],
                                $options[ManufacturingOrderState::TO_CLOSE->value],
                                $options[ManufacturingOrderState::CANCEL->value],
                            );
                        } else {
                            foreach ([ManufacturingOrderState::TO_APPROVE, ManufacturingOrderState::PROGRESS, ManufacturingOrderState::TO_CLOSE, ManufacturingOrderState::CANCEL] as $state) {
                                if ($currentState !== $state) {
                                    unset($options[$state->value]);
                                }
                            }

                            if ($currentState) {
                                $options[$currentState->value] = $currentState->getLabel();
                            }
                        }

                        return $options;
                    })
                    ->default(ManufacturingOrderState::DRAFT)
                    ->disabled()
                    ->dehydrated(),

                Section::make(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.title'))
                    ->columns(2)
                    ->schema(fn ($record) => [
                        Group::make()
                            ->columns(1)
                            ->schema([
                                Select::make('product_id')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.product'))
                                    ->relationship(
                                        'product',
                                        'name',
                                        fn (Builder $query, Get $get, $state) => $query
                                            ->withTrashed()
                                            ->where(hide_deleted_unless_selected($state))
                                            ->where('type', ProductType::GOODS)
                                            ->whereNull('is_configurable')
                                            ->where(owned_by_company($get('company_id')))
                                    )
                                    ->getOptionLabelFromRecordUsing(fn (Product $record): string => $record->name)
                                    ->searchable()
                                    ->preload()
                                    ->native(false)
                                    ->wrapOptionLabels(false)
                                    ->live()
                                    ->disabled(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                                    ->getOptionLabelFromRecordUsing(function ($record): string {
                                        return $record->name.($record->trashed() ? ' (Deleted)' : '');
                                    })
                                    ->wrapOptionLabels(false)
                                    ->disableOptionWhen(function ($label, $value, $state, $component) {
                                        $isDeleted = str_contains($label, ' (Deleted)');

                                        $isDuplicate = false;

                                        if ($component?->getParentRepeater()) {
                                            $repeater = $component->getParentRepeater();

                                            $isDuplicate = collect($repeater->getState())
                                                ->pluck(
                                                    (string) str($component->getStatePath())
                                                        ->after("{$repeater->getStatePath()}.")
                                                        ->after('.'),
                                                )
                                                ->flatten()
                                                ->diff(Arr::wrap($state))
                                                ->filter(fn (mixed $siblingItemState): bool => filled($siblingItemState))
                                                ->contains($value);
                                        }

                                        return $isDeleted || $isDuplicate;
                                    })
                                    ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                                        $product = Product::query()->withTrashed()->find($state);

                                        if (! $product) {
                                            $set('uom_id', null);
                                            $set('bill_of_material_id', null);
                                            $set('rawMaterialMoves', []);
                                            $set('workOrders', []);

                                            return;
                                        }

                                        $set('uom_id', $product->uom_id ?: static::getDefaultUomId());

                                        $set('company_id', $product->company_id ?? current_company_id());

                                        $billOfMaterialId = BillOfMaterial::defaultIdFor($product);

                                        if (! $billOfMaterialId) {
                                            $set('bill_of_material_id', null);
                                            $set('rawMaterialMoves', []);
                                            $set('workOrders', []);

                                            return;
                                        }

                                        if ($get('bill_of_material_id') !== $billOfMaterialId) {
                                            $set('bill_of_material_id', $billOfMaterialId);
                                        }

                                        static::applyBillOfMaterialDefaults(
                                            $set,
                                            BillOfMaterial::query()->withTrashed()->find($billOfMaterialId),
                                            $product,
                                            (float) ($get('quantity') ?: 1),
                                            $get('uom_id'),
                                        );
                                    })
                                    ->required(),
                                TextEntry::make('sale_order_customer')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.customer'))
                                    ->state(fn (?Order $record): ?string => $record?->saleOrder?->partner?->name)
                                    ->url(fn (?Order $record): ?string => $record?->sale_order_id
                                        ? QuotationResource::getUrl('view', ['record' => $record->sale_order_id])
                                        : null)
                                    ->color(fn (?Order $record): ?string => $record?->sale_order_id ? 'primary' : null)
                                    ->placeholder('—')
                                    ->visible(fn (): bool => Package::isPluginInstalled('sales')),
                                TextEntry::make('sale_order_destination_country')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.destination-country'))
                                    ->state(fn (?Order $record): ?string => $record?->saleOrder?->partner?->country?->name)
                                    ->placeholder('—')
                                    ->visible(fn (): bool => Package::isPluginInstalled('sales')),
                                static::getQuantityUomField(),
                                TextEntry::make('process_loss')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.process-loss'))
                                    ->state(fn (Get $get): string => Order::formatLoss(
                                        static::sumComponentQuantity($get) - static::toOrderCommonUom($get, (float) ($get('quantity') ?: 0), $get('uom_id')),
                                        static::sumComponentQuantity($get),
                                    ))
                                    ->visible(fn (Get $get): bool => static::usesActualQuantity($get)),
                                TextEntry::make('total_loss')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.total-loss'))
                                    ->state(function (?Order $record): ?string {
                                        $totalLoss = $record?->totalLoss();

                                        return $totalLoss ? Order::formatLoss($totalLoss['loss'], $totalLoss['input']) : null;
                                    })
                                    ->visible(fn (?Order $record): bool => filled($record?->totalLoss())),
                                Select::make('bill_of_material_id')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.bill-of-material'))
                                    ->relationship(
                                        'billOfMaterial',
                                        'code',
                                        modifyQueryUsing: function (Get $get, Builder $query, $state): void {
                                            $product = Product::query()->withTrashed()->find($get('product_id'));

                                            if (! $product) {
                                                $query->whereRaw('1 = 0');

                                                return;
                                            }

                                            $productIds = array_filter([$product->id, $product->parent_id]);

                                            $query->withTrashed()
                                                ->where(hide_deleted_unless_selected($state))
                                                ->whereIn('product_id', $productIds)
                                                ->where(owned_by_company($get('company_id')));
                                        }
                                    )
                                    ->getOptionLabelFromRecordUsing(fn (BillOfMaterial $record): string => ManufacturingOrderResource::getBillOfMaterialLabel($record))
                                    ->searchable()
                                    ->preload()
                                    ->native(false)
                                    ->wrapOptionLabels(false)
                                    ->live()
                                    ->disabled(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                                    ->registerActions([
                                        Action::make('confirmBillOfMaterialChange')
                                            ->requiresConfirmation()
                                            ->color('warning')
                                            ->modalIcon('heroicon-o-exclamation-triangle')
                                            ->modalIconColor('warning')
                                            ->modalHeading(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.bill-of-material-change.heading'))
                                            ->modalDescription(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.bill-of-material-change.description'))
                                            ->modalSubmitActionLabel(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.bill-of-material-change.submit'))
                                            ->action(function (array $arguments, Set $set, Get $get): void {
                                                $set('bill_of_material_id', $arguments['bill_of_material_id'] ?? null);

                                                static::applyBillOfMaterialDefaults(
                                                    $set,
                                                    BillOfMaterial::query()->withTrashed()->find($arguments['bill_of_material_id'] ?? null),
                                                    Product::query()->withTrashed()->find($get('product_id')),
                                                    (float) ($get('quantity') ?: 1),
                                                    $get('uom_id'),
                                                );
                                            }),
                                    ])
                                    ->afterStateUpdated(function (Select $component, Set $set, Get $get, ?string $state, mixed $old): void {
                                        $hasFilledLines = filled($get('rawMaterialMoves')) || filled($get('workOrders'));

                                        if (filled($old) && (string) $old !== (string) $state && $hasFilledLines) {
                                            $set('bill_of_material_id', $old);

                                            $component->getLivewire()->mountAction(
                                                'confirmBillOfMaterialChange',
                                                ['bill_of_material_id' => $state],
                                                ['schemaComponent' => $component->getKey()],
                                            );

                                            return;
                                        }

                                        static::applyBillOfMaterialDefaults(
                                            $set,
                                            BillOfMaterial::query()->withTrashed()->find($state),
                                            Product::query()->withTrashed()->find($get('product_id')),
                                            (float) ($get('quantity') ?: 1),
                                            $get('uom_id'),
                                        );
                                    }),
                            ]),
                        Group::make()
                            ->columns(1)
                            ->schema([
                                DateTimePicker::make('started_at')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.scheduled-date'))
                                    ->native(false)
                                    ->default(now())
                                    ->seconds(false)
                                    ->required()
                                    ->disabled(fn (?Order $record) => $record && in_array($record->state, [ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL])),
                                DateTimePicker::make('finished_at')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.scheduled-end'))
                                    ->default(now())
                                    ->seconds(false)
                                    ->disabled()
                                    ->visible(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT),
                                Select::make('assigned_user_id')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.responsible'))
                                    ->relationship('assignedUser', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->native(false)
                                    ->default(Auth::id())
                                    ->disabled(fn (?Order $record) => $record && in_array($record->state, [ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL])),
                            ]),
                    ]),

                Tabs::make('manufacturing-order-tabs')
                    ->tabs([
                        Tab::make(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.title'))
                            ->schema([
                                static::getComponentsRepeater(),
                            ]),
                        Tab::make(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.title'))
                            ->visible(ManufacturingOrderResource::getOperationSettings()->enable_work_orders)
                            ->schema([
                                static::getWorkOrdersRepeater(),
                            ]),
                        Tab::make(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.title'))
                            ->hidden(! ManufacturingOrderResource::getOperationSettings()->enable_byproducts)
                            ->schema([
                                static::getActualByproductsRepeater(),
                                RepeatableEntry::make('by_products_preview')
                                    ->hiddenLabel()
                                    ->contained(false)
                                    ->visible(fn (Get $get, ?Order $record): bool => ! static::isEditingActualQuantities($get, $record)
                                        && static::getByproductsPreviewRows($get, $record) !== [])
                                    ->state(fn (Get $get, ?Order $record): array => static::getByproductsPreviewRows($get, $record))
                                    ->table([
                                        InfolistTableColumn::make('product')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.product')),
                                        InfolistTableColumn::make('to')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.to')),
                                        InfolistTableColumn::make('to_produce')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.to-produce')),
                                        InfolistTableColumn::make('uom')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.uom')),
                                    ])
                                    ->schema([
                                        TextEntry::make('product')
                                            ->hiddenLabel()
                                            ->placeholder('—'),
                                        TextEntry::make('to')
                                            ->hiddenLabel()
                                            ->placeholder('—'),
                                        TextEntry::make('to_produce')
                                            ->hiddenLabel(),
                                        TextEntry::make('uom')
                                            ->hiddenLabel()
                                            ->placeholder('—'),
                                    ]),
                                TextEntry::make('by_products_process_note')
                                    ->hiddenLabel()
                                    ->visible(fn (Get $get, ?Order $record): bool => ! static::isEditingActualQuantities($get, $record)
                                        && static::getByproductsPreviewRows($get, $record) === [])
                                    ->state(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.process-note')),
                            ]),
                        Tab::make(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.miscellaneous.title'))
                            ->schema([
                                Grid::make(2)
                                    ->schema([
                                        Select::make('operation_type_id')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.miscellaneous.fields.operation-type'))
                                            ->relationship(
                                                'operationType',
                                                'name',
                                                fn (Builder $query, Get $get, $state) => $query
                                                    ->withTrashed()
                                                    ->where(hide_deleted_unless_selected($state))
                                                    ->where('type', 'manufacture')
                                                    ->where(owned_by_company($get('company_id')))
                                            )
                                            ->getOptionLabelFromRecordUsing(fn (OperationType $record): string => ManufacturingOrderResource::getOperationTypeLabel($record))
                                            ->searchable()
                                            ->preload()
                                            ->native(false)
                                            ->wrapOptionLabels(false)
                                            ->live()
                                            ->required()
                                            ->disabled(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                                                $operationType = OperationType::query()->withTrashed()->find($state);

                                                $sourceLocationId = $operationType?->source_location_id;
                                                $set('source_location_id', $sourceLocationId);
                                                $set('destination_location_id', $operationType?->destination_location_id);

                                                $sourceLocation = $sourceLocationId ? Location::query()->withTrashed()->find($sourceLocationId) : null;
                                                $displayFrom = $sourceLocation?->full_name ?? '—';

                                                foreach (array_keys($get('rawMaterialMoves') ?? []) as $key) {
                                                    $set("rawMaterialMoves.{$key}.operation_type_id", $operationType?->id);
                                                    $set("rawMaterialMoves.{$key}.source_location_id", $sourceLocationId);
                                                    $set("rawMaterialMoves.{$key}.display_from", $displayFrom);
                                                }
                                            }),
                                        Select::make('source_location_id')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.miscellaneous.fields.source'))
                                            ->relationship('sourceLocation', 'full_name', fn (Builder $query, Get $get, $state) => $query
                                                ->withTrashed()
                                                ->where(hide_deleted_unless_selected($state))
                                                ->where(owned_by_company($get('company_id'))))
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->native(false)
                                            ->disabled(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                                            ->visible(ManufacturingOrderResource::getWarehouseSettings()->enable_locations)
                                            ->wrapOptionLabels(false)
                                            ->live()
                                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                                                $sourceLocation = $state ? Location::query()->withTrashed()->find($state) : null;
                                                $displayFrom = $sourceLocation?->full_name ?? '—';

                                                foreach (array_keys($get('rawMaterialMoves') ?? []) as $key) {
                                                    $set("rawMaterialMoves.{$key}.source_location_id", $state);
                                                    $set("rawMaterialMoves.{$key}.display_from", $displayFrom);
                                                }
                                            }),
                                        Select::make('destination_location_id')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.miscellaneous.fields.finished-products-location'))
                                            ->relationship('destinationLocation', 'full_name', fn (Builder $query, Get $get, $state) => $query
                                                ->withTrashed()
                                                ->where(hide_deleted_unless_selected($state))
                                                ->where(owned_by_company($get('company_id'))))
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->native(false)
                                            ->wrapOptionLabels(false)
                                            ->live()
                                            ->disabled(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                                            ->visible(ManufacturingOrderResource::getWarehouseSettings()->enable_locations)
                                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                                $set('destination_location_id', $state);
                                            }),
                                        Select::make('company_id')
                                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.miscellaneous.fields.company'))
                                            ->relationship('company', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->native(false)
                                            ->disabled(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                                            ->default(current_company_id())
                                            ->live()
                                            ->afterStateUpdated(fn (Set $set, Get $get, $state) => clear_foreign_company_values($set, $get, [
                                                'product_id'              => Product::class,
                                                'bill_of_material_id'     => BillOfMaterial::class,
                                                'operation_type_id'       => OperationType::class,
                                                'source_location_id'      => Location::class,
                                                'destination_location_id' => Location::class,
                                            ], $state)),
                                        ...$customFormFields,
                                    ]),
                            ]),
                    ]),

                Hidden::make('destination_location_id'),
            ])
            ->columns(1);
    }

    private static function applyBillOfMaterialDefaults(
        Set $set,
        ?BillOfMaterial $billOfMaterial,
        ?Product $product = null,
        float $quantity = 1,
        ?int $uomId = null
    ): void {
        if (! $billOfMaterial) {
            $set('rawMaterialMoves', []);

            $set('workOrders', []);

            return;
        }

        if ($billOfMaterial->operation_type_id) {
            $operationType = OperationType::withoutGlobalScope(CompanyScope::class)->withTrashed()->find($billOfMaterial->operation_type_id);
        } else {
            $operationType = OperationType::query()->withTrashed()
                ->where('type', 'manufacture')
                ->where('company_id', $billOfMaterial->company_id ?? current_company_id())
                ->first();
        }

        $set('operation_type_id', $operationType?->id);

        $set('source_location_id', $operationType?->source_location_id);

        $set('destination_location_id', $operationType?->destination_location_id);

        if (! $uomId) {
            $set('uom_id', $billOfMaterial->uom_id ?: static::getDefaultUomId());
        }

        $set('company_id', $billOfMaterial->company_id ?? current_company_id());

        $effectiveQuantity = static::convertOrderQuantityToBillOfMaterialUom($billOfMaterial, $quantity, $uomId);

        $set('rawMaterialMoves', static::getComponentRepeaterState($billOfMaterial, $effectiveQuantity));

        $set('actual_byproducts', $billOfMaterial->uses_actual_quantity
            ? static::getActualByproductsState($billOfMaterial, $effectiveQuantity)
            : []);

        $set('workOrders', static::getWorkOrderRepeaterState(
            $billOfMaterial,
            $product ?? $billOfMaterial->product,
            $effectiveQuantity,
        ));
    }

    private static function getQuantityUomField(): FusedGroup
    {
        return FusedGroup::make([
            TextInput::make('quantity_producing')
                ->numeric()
                ->minValue(0)
                ->step('0.0001')
                ->default(0)
                ->live(debounce: 300)
                ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                    $billOfMaterial = BillOfMaterial::query()->withTrashed()->find($get('bill_of_material_id'));
                    $product = Product::query()->withTrashed()->find($get('product_id'));

                    static::applyQuantityProducingDefaults(
                        $set,
                        $billOfMaterial,
                        $product,
                        (float) ($state ?: 0),
                        $get('uom_id'),
                        $get('rawMaterialMoves') ?? [],
                        $get('workOrders') ?? [],
                    );
                })
                ->required(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                ->hidden(fn (?Order $record) => ! $record || $record->state === ManufacturingOrderState::DRAFT)
                ->disabled(fn (?Order $record) => ($record && in_array($record->state, [ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL])) || static::isWeighingLocked($record))
                ->columnSpan(1),
            TextInput::make('quantity')
                ->numeric()
                ->minValue(0.0001)
                ->step('0.0001')
                ->default(1)
                ->live(debounce: 300)
                ->afterStateUpdated(function (Set $set, Get $get, ?Order $record, mixed $state, mixed $old): void {
                    $billOfMaterial = BillOfMaterial::query()->withTrashed()->find($get('bill_of_material_id'));
                    $product = Product::query()->withTrashed()->find($get('product_id'));

                    if ($billOfMaterial?->uses_actual_quantity) {
                        static::rescaleActualQuantities(
                            $set,
                            $get,
                            $record,
                            $billOfMaterial,
                            static::convertOrderQuantityToBillOfMaterialUom($billOfMaterial, (float) ($old ?: 1), $get('uom_id')),
                            static::convertOrderQuantityToBillOfMaterialUom($billOfMaterial, (float) ($state ?: 1), $get('uom_id')),
                        );

                        return;
                    }

                    static::applyBillOfMaterialDefaults(
                        $set,
                        $billOfMaterial,
                        $product,
                        (float) ($state ?: 1),
                        $get('uom_id'),
                    );
                })
                ->rules([
                    fn (Get $get): Closure => static::actualOutputWithinInputRule($get),
                ])
                ->disabled(fn (?Order $record) => ($record && $record->state !== ManufacturingOrderState::DRAFT) || static::isWeighingLocked($record))
                ->prefix(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT ? '/' : null)
                ->required()
                ->columnSpan(fn (?Order $record): int => $record && $record->state !== ManufacturingOrderState::DRAFT ? 2 : 3),
            Select::make('uom_id')
                ->hiddenLabel()
                ->native(false)
                ->required()
                ->searchable()
                ->preload()
                ->disabled(fn (?Order $record) => $record && $record->state !== ManufacturingOrderState::DRAFT)
                ->live()
                ->afterStateUpdated(function (Set $set, Get $get, ?Order $record, mixed $state, mixed $old): void {
                    $billOfMaterial = BillOfMaterial::query()->withTrashed()->find($get('bill_of_material_id'));

                    if (! $billOfMaterial) {
                        return;
                    }

                    if ($billOfMaterial->uses_actual_quantity) {
                        $quantity = (float) ($get('quantity') ?: 1);

                        static::rescaleActualQuantities(
                            $set,
                            $get,
                            $record,
                            $billOfMaterial,
                            static::convertOrderQuantityToBillOfMaterialUom($billOfMaterial, $quantity, $old ? (int) $old : null),
                            static::convertOrderQuantityToBillOfMaterialUom($billOfMaterial, $quantity, $state ? (int) $state : null),
                        );

                        return;
                    }

                    $uomId = $state ? (int) $state : null;
                    $product = Product::query()->withTrashed()->find($get('product_id'));
                    $stateValue = $get('state');
                    $isDraft = $stateValue === null || $stateValue === ManufacturingOrderState::DRAFT->value;

                    if ($isDraft) {
                        $effectiveQuantity = static::convertOrderQuantityToBillOfMaterialUom(
                            $billOfMaterial,
                            (float) ($get('quantity') ?: 1),
                            $uomId,
                        );

                        $quantityMultiplier = $billOfMaterial->getQuantityMultiplier($effectiveQuantity);

                        $bomLinesById = $billOfMaterial->lines()->get()->keyBy('id');

                        $updatedMoves = [];

                        foreach (($get('rawMaterialMoves') ?? []) as $key => $move) {
                            $bomLineId = $move['bom_line_id'] ?? null;

                            if ($bomLineId && $bomLinesById->has($bomLineId)) {
                                $move['product_uom_qty'] = round((float) $bomLinesById->get($bomLineId)->quantity * $quantityMultiplier, 4);
                            }

                            $updatedMoves[$key] = $move;
                        }

                        $set('rawMaterialMoves', $updatedMoves);

                        $updatedWorkOrders = [];

                        foreach (($get('workOrders') ?? []) as $key => $workOrder) {
                            $workOrder['quantity_remaining'] = round($effectiveQuantity, 4);

                            $updatedWorkOrders[$key] = $workOrder;
                        }

                        $set('workOrders', $updatedWorkOrders);

                        return;
                    }

                    static::applyQuantityProducingDefaults(
                        $set,
                        $billOfMaterial,
                        $product,
                        (float) ($get('quantity_producing') ?: 0),
                        $uomId,
                        $get('rawMaterialMoves') ?? [],
                        $get('workOrders') ?? [],
                    );
                })
                ->relationship(
                    'uom',
                    'name',
                    function (Builder $query, Get $get): Builder {
                        $product = Product::query()->withTrashed()->find($get('product_id'));
                        $categoryId = $product?->uom?->category_id;

                        return $query
                            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
                            ->orderBy('name');
                    },
                )
                ->default(fn (Get $get): ?int => Product::query()->withTrashed()->find($get('product_id'))?->uom_id)
                ->placeholder(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.uom-placeholder'))
                ->columnSpan(1),
        ])
            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.sections.general.fields.quantity'))
            ->columns(4);
    }

    private static function getComponentsRepeater(): Repeater
    {
        return Repeater::make('rawMaterialMoves')
            ->relationship('rawMaterialMoves')
            ->hiddenLabel()
            ->disabled(fn (?Order $record): bool => static::isClosed($record))
            ->defaultItems(0)
            ->addActionLabel(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.add-action'))
            ->addable(fn (?Order $record): bool => ! static::isWeighingLocked($record))
            ->deletable(fn (?Order $record): bool => ! static::isWeighingLocked($record))
            ->reorderable(false)
            ->compact()
            ->extraItemActions([
                Action::make('createPurchase')
                    ->tooltip(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-purchase'))
                    ->icon('heroicon-m-shopping-cart')
                    ->url(fn (array $arguments, Get $get, $livewire): ?string => static::createPurchaseUrl(
                        $livewire->getRecord(),
                        $get("rawMaterialMoves.{$arguments['item']}.id"),
                    ))
                    ->openUrlInNewTab()
                    ->visible(fn (array $arguments, Get $get, $livewire): bool => static::createPurchaseUrl(
                        $livewire->getRecord(),
                        $get("rawMaterialMoves.{$arguments['item']}.id"),
                    ) !== null),
                Action::make('createManufacturingOrder')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-manufacturing-order.label'))
                    ->tooltip(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-manufacturing-order.label'))
                    ->icon('heroicon-m-building-storefront')
                    ->requiresConfirmation()
                    ->modalDescription(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-manufacturing-order.description'))
                    ->modalHidden(fn (array $arguments, Get $get, $livewire): bool => ! static::componentBillOfMaterialId(
                        $livewire->getRecord(),
                        $get("rawMaterialMoves.{$arguments['item']}.product_id"),
                    ))
                    ->visible(fn (array $arguments, Get $get, $livewire): bool => static::shortageToManufacture(
                        $livewire->getRecord(),
                        $get("rawMaterialMoves.{$arguments['item']}.id"),
                    ) !== null)
                    ->action(function (array $arguments, Get $get, $livewire): void {
                        $move = static::shortageToManufacture(
                            $livewire->getRecord(),
                            $get("rawMaterialMoves.{$arguments['item']}.id"),
                        );

                        if (! $move) {
                            return;
                        }

                        if (! static::componentBillOfMaterialId($livewire->getRecord(), $move->product_id)) {
                            Notification::make()
                                ->warning()
                                ->title(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-manufacturing-order.no-bill-of-material.title'))
                                ->body(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-manufacturing-order.no-bill-of-material.body', ['product' => $move->product?->name]))
                                ->send();

                            return;
                        }

                        $order = app(SaleOrderManufacturer::class)->createForShortage($move);

                        Notification::make()
                            ->success()
                            ->title(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-manufacturing-order.notification', ['order' => $order->name]))
                            ->actions([
                                Action::make('open')
                                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.create-manufacturing-order.open'))
                                    ->url(ManufacturingOrderResource::getUrl('edit', ['record' => $order]), shouldOpenInNewTab: true),
                            ])
                            ->send();
                    }),
                Action::make('openPurchase')
                    ->tooltip(fn (array $arguments, Get $get, $livewire): ?string => static::openPurchaseTooltip(
                        $livewire->getRecord(),
                        $get("rawMaterialMoves.{$arguments['item']}.id"),
                    ))
                    ->icon('heroicon-m-truck')
                    ->color('gray')
                    ->url(fn (array $arguments, Get $get, $livewire): ?string => static::openPurchaseUrl(
                        $livewire->getRecord(),
                        $get("rawMaterialMoves.{$arguments['item']}.id"),
                    ))
                    ->openUrlInNewTab()
                    ->visible(fn (array $arguments, Get $get, $livewire): bool => static::openPurchaseTooltip(
                        $livewire->getRecord(),
                        $get("rawMaterialMoves.{$arguments['item']}.id"),
                    ) !== null),
            ])
            ->table(fn ($record) => [
                RepeaterTableColumn::make('product_id')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.component')),
                RepeaterTableColumn::make('rendered_display_from')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.from'))
                    ->visible(ManufacturingOrderResource::getWarehouseSettings()->enable_locations),
                RepeaterTableColumn::make('product_uom_qty')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.to-consume')),
                RepeaterTableColumn::make('quantity')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.quantity'))
                    ->visible(fn () => $record?->rawMaterialMoves->contains(fn ($move) => $move->id && $move->state !== MoveState::DRAFT)),
                RepeaterTableColumn::make('uom_id')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.uom')),
                RepeaterTableColumn::make('rendered_display_forecast')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.forecast'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->schema([
                Hidden::make('name'),
                Hidden::make('operation_type_id')
                    ->default(fn (Get $get): mixed => $get('../../operation_type_id')),
                Hidden::make('bom_line_id'),
                Hidden::make('is_quantity_typed')
                    ->dehydrated(false),
                Hidden::make('source_location_id')
                    ->default(fn (Get $get): mixed => $get('../../source_location_id')),
                Hidden::make('display_from')
                    ->default(function (Get $get): string {
                        $sourceLocation = Location::query()->withTrashed()->find($get('../../source_location_id'));

                        return $sourceLocation?->full_name ?? '—';
                    }),
                Hidden::make('display_forecast'),
                Select::make('product_id')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.component'))
                    ->relationship(
                        'product',
                        'name',
                        fn (Builder $query, Get $get, $state) => $query
                            ->withTrashed()
                            ->where(hide_deleted_unless_selected($state))
                            ->where('type', ProductType::GOODS)
                            ->whereNull('is_configurable')
                            ->where(owned_by_company($get('../../company_id'))),
                    )
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->wrapOptionLabels(false)
                    ->live()
                    ->getOptionLabelFromRecordUsing(function ($record): string {
                        return $record->name.($record->trashed() ? ' (Deleted)' : '');
                    })
                    ->wrapOptionLabels(false)
                    ->disableOptionWhen(function ($label, $value, $state, $component) {
                        $isDeleted = str_contains($label, ' (Deleted)');

                        $isDuplicate = false;

                        if ($component?->getParentRepeater()) {
                            $repeater = $component->getParentRepeater();

                            $isDuplicate = collect($repeater->getState())
                                ->pluck(
                                    (string) str($component->getStatePath())
                                        ->after("{$repeater->getStatePath()}.")
                                        ->after('.'),
                                )
                                ->flatten()
                                ->diff(Arr::wrap($state))
                                ->filter(fn (mixed $siblingItemState): bool => filled($siblingItemState))
                                ->contains($value);
                        }

                        return $isDeleted || $isDuplicate;
                    })
                    ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                        $product = Product::query()->withTrashed()->find($state);

                        $uomId = $product?->uom_id ?: static::getDefaultUomId();

                        $set('uom_id', $uomId);
                    })
                    ->required()
                    ->disabled(fn ($record): bool => $record instanceof Move && $record->id && $record->state !== MoveState::DRAFT),
                TextEntry::make('rendered_display_from')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.from'))
                    ->state(function (Get $get): string {
                        $sourceLocation = Location::query()->withTrashed()->find($get('source_location_id'));

                        if ($sourceLocation) {
                            return $sourceLocation->full_name;
                        }

                        return (string) ($get('display_from') ?: '—');
                    }),
                TextInput::make('product_uom_qty')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.to-consume'))
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set) => $set('is_quantity_typed', true))
                    ->required()
                    ->suffix(function (Get $get, $record): mixed {
                        if ($record instanceof Move && $record->isAwaitingReservation()) {
                            return static::shortageIcon(static::notReservedTooltip($record));
                        }

                        if (
                            $get('../../state') !== ManufacturingOrderState::DRAFT->value
                            || ! $get('product_id')
                            || (float) ($get('product_uom_qty') ?? 0) <= 0
                            || ($record?->forecast_availability ?? 1) > 0
                        ) {
                            return null;
                        }

                        return static::shortageIcon(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.to-consume-tooltip'));
                    })
                    ->disabled(fn ($record): bool => $record instanceof Move && $record->id && ($record->state !== MoveState::DRAFT || static::isWeighingLocked($record->rawMaterialOrder))),
                TextInput::make('quantity')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.quantity'))
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(99999999999)
                    ->default(0)
                    ->required()
                    ->afterStateUpdated(function ($record, $livewire): void {
                        if ($record instanceof Move && $livewire instanceof EditManufacturingOrder) {
                            $livewire->typedComponentIds[] = $record->id;
                        }
                    })
                    ->visible(fn (Get $get): bool => $get('../../state') !== ManufacturingOrderState::DRAFT->value)
                    ->disabled(fn ($record): bool => ! ($record instanceof Move && $record->id) || in_array($record->state, [MoveState::DONE, MoveState::CANCELED]) || static::isWeighingLocked($record->rawMaterialOrder)),
                // ->suffixAction(fn (Move $record) => static::getMoveLinesAction($record)),
                Select::make('uom_id')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.uom'))
                    ->default(fn (Get $get): ?int => Product::query()->withTrashed()->find($get('product_id'))?->uom_id)
                    ->relationship(
                        'uom',
                        'name',
                        function (Builder $query, Get $get): Builder {
                            $product = Product::query()->withTrashed()->find($get('product_id'));
                            $categoryId = $product?->uom?->category_id;

                            return $query
                                ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
                                ->orderBy('name');
                        },
                    )
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->wrapOptionLabels(false)
                    ->required()
                    ->disabled(fn ($record): bool => $record instanceof Move && $record->id && $record->state !== MoveState::DRAFT),
                TextEntry::make('rendered_display_forecast')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.forecast'))
                    ->state(fn (Get $get): string => (string) ($get('display_forecast') ?: '—')),
            ]);
    }

    private static function getWorkOrdersRepeater(): Repeater
    {
        return Repeater::make('workOrders')
            ->relationship('workOrders')
            ->hiddenLabel()
            ->disabled(fn (?Order $record): bool => static::isClosed($record))
            ->defaultItems(0)
            ->addActionLabel(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.add-action'))
            ->reorderable(false)
            ->compact()
            ->extraItemActions([
                Action::make('openWorkOrder')
                    ->tooltip(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.actions.open-work-order.tooltip'))
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url(fn (array $arguments, Get $get): ?string => filled($get("workOrders.{$arguments['item']}.id"))
                        ? WorkOrderResource::getUrl('view', [
                            'record' => $get("workOrders.{$arguments['item']}.id"),
                        ])
                        : null)
                    ->openUrlInNewTab()
                    ->visible(fn (array $arguments, Get $get): bool => filled($get("workOrders.{$arguments['item']}.id"))),
            ])
            ->table(fn ($record) => [
                RepeaterTableColumn::make('name')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.operation')),
                RepeaterTableColumn::make('work_center_id')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.work-center')),
                RepeaterTableColumn::make('rendered_display_product')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.product')),
                RepeaterTableColumn::make('rendered_display_lot_serial')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.lot-serial')),
                RepeaterTableColumn::make('rendered_display_quantity_remaining')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.quantity-remaining'))
                    ->visible(fn () => $record && ! in_array($record->state, [ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL])),
                RepeaterTableColumn::make('rendered_display_quantity_produced')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.quantity-produced'))
                    ->visible(fn () => $record && in_array($record->state, [ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL])),
                RepeaterTableColumn::make('started_at')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.start'))
                    ->toggleable(isToggledHiddenByDefault: true),
                RepeaterTableColumn::make('finished_at')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.end'))
                    ->toggleable(isToggledHiddenByDefault: true),
                RepeaterTableColumn::make('expected_duration')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.expected-duration')),
                RepeaterTableColumn::make('rendered_display_real_duration')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.real-duration')),
                RepeaterTableColumn::make('state')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.status'))
                    ->visible(fn () => $record && $record?->state !== ManufacturingOrderState::DRAFT)
                    ->resizable(),
            ])
            ->schema([
                Hidden::make('operation_id'),
                TextInput::make('name')
                    ->hiddenLabel()
                    ->required()
                    ->disabled(fn ($record): bool => $record && ! in_array($record->state, [WorkOrderState::PENDING, WorkOrderState::WAITING])),
                Hidden::make('product_id')
                    ->default(fn (Get $get): mixed => $get('../../product_id')),
                Hidden::make('duration')
                    ->default(0),
                Hidden::make('quantity_remaining')
                    ->default(fn (Get $get): float => (float) ($get('../../quantity') ?: 0)),
                Hidden::make('display_product')
                    ->default(function (Get $get): string {
                        $product = Product::query()->withTrashed()->find($get('../../product_id'));

                        return $product?->name ?? '—';
                    }),

                Select::make('work_center_id')
                    ->hiddenLabel()
                    ->relationship(
                        'workCenter',
                        'name',
                        fn (Builder $query, Get $get, $state) => $query
                            ->withTrashed()
                            ->where(hide_deleted_unless_selected($state))
                            ->where(owned_by_company($get('../../company_id'))),
                    )
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->wrapOptionLabels(false)
                    ->required()
                    ->disabled(fn ($record): bool => $record && ! in_array($record->state, [WorkOrderState::PENDING, WorkOrderState::WAITING])),
                TextEntry::make('rendered_display_product')
                    ->hiddenLabel()
                    ->state(function (Get $get): string {
                        $workOrderId = $get('id');

                        if ($workOrderId) {
                            $workOrder = WorkOrder::query()->with(['product'])->find($workOrderId);

                            if ($workOrder?->product) {
                                return $workOrder->product->name;
                            }
                        }

                        $product = Product::query()->withTrashed()->find($get('product_id'));

                        if ($product) {
                            return $product->name;
                        }

                        return (string) ($get('display_product') ?: '—');
                    }),
                TextEntry::make('rendered_display_lot_serial')
                    ->hiddenLabel()
                    ->state(function (Get $get): string {
                        $workOrderId = $get('id');

                        if (! $workOrderId) {
                            return '—';
                        }

                        return WorkOrder::query()
                            ->with('manufacturingOrder.producingLot')
                            ->find($workOrderId)
                            ?->manufacturingOrder
                            ?->producingLot
                            ?->name ?? '—';
                    }),
                TextEntry::make('rendered_display_quantity_remaining')
                    ->hiddenLabel()
                    ->state(function (Get $get): string {
                        $workOrderId = $get('id');

                        if ($workOrderId) {
                            $workOrder = WorkOrder::query()->find($workOrderId);

                            if ($workOrder) {
                                return number_format((float) $workOrder->quantity_remaining, 4);
                            }
                        }

                        return number_format((float) ($get('quantity_remaining') ?: 0), 4);
                    }),
                TextEntry::make('rendered_display_quantity_produced')
                    ->hiddenLabel()
                    ->state(fn (Get $get): string => number_format((float) ($get('quantity_produced') ?: 0), 4)),
                DateTimePicker::make('started_at')
                    ->hiddenLabel()
                    ->live()
                    ->native(false)
                    ->seconds(true)
                    ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                        if (blank($state)) {
                            return;
                        }

                        $expectedDuration = (float) parse_float_time((string) ($get('expected_duration') ?: '00:00'), 'minutes');
                        $finishedAt = Carbon::parse($state)
                            ->addSeconds((int) round($expectedDuration * 60));

                        $set(
                            'finished_at',
                            $finishedAt->format('Y-m-d H:i:s')
                        );
                    })
                    ->disabled(fn ($record): bool => $record && ! in_array($record->state, [WorkOrderState::PENDING, WorkOrderState::WAITING])),
                DateTimePicker::make('finished_at')
                    ->hiddenLabel()
                    ->native(false)
                    ->seconds(true)
                    ->disabled(fn ($record): bool => $record && ! in_array($record->state, [WorkOrderState::PENDING, WorkOrderState::WAITING])),
                TextInput::make('expected_duration')
                    ->hiddenLabel()
                    ->default('00:00')
                    ->afterStateHydrated(function (TextInput $component, mixed $state): void {
                        $component->state(format_float_time((float) ($state ?: 0), 'minutes'));
                    })
                    ->dehydrateStateUsing(fn (?string $state): float => parse_float_time($state, 'minutes'))
                    ->required()
                    ->disabled(fn ($record): bool => in_array($record?->state, [WorkOrderState::DONE, WorkOrderState::CANCEL])),
                TextEntry::make('rendered_display_real_duration')
                    ->hiddenLabel()
                    ->state(fn (Get $get): string => format_float_time((float) ($get('duration') ?: 0), 'minutes')),
                TextEntry::make('state')
                    ->hiddenLabel()
                    ->badge()
                    ->suffixActions([
                        Action::make('button_start')
                            ->icon('heroicon-m-play-circle')
                            ->color('success')
                            ->size(Size::Large)
                            ->databaseTransaction()
                            ->visible(function (?WorkOrder $record): bool {
                                if (! $record) {
                                    return false;
                                }

                                $productionState = $record->manufacturingOrder?->state;

                                return ! in_array($productionState, [
                                    ManufacturingOrderState::DRAFT,
                                    ManufacturingOrderState::DONE,
                                    ManufacturingOrderState::CANCEL,
                                ], true)
                                    && $record->working_state !== WorkCenterWorkingState::BLOCKED
                                    && ! in_array($record->state, [WorkOrderState::DONE, WorkOrderState::CANCEL], true)
                                    && ! $record->is_user_working;
                            })
                            ->action(function (WorkOrder $record, Set $set): void {
                                $record->start();

                                $record->refresh();
                                $record->manufacturingOrder?->refresh();

                                static::syncWorkOrderDisplayState($set, $record);
                                static::syncManufacturingOrderDisplayState($set, $record->manufacturingOrder);
                            }),
                        Action::make('button_pending')
                            ->icon('heroicon-m-pause-circle')
                            ->color('warning')
                            ->size(Size::Large)
                            ->databaseTransaction()
                            ->visible(function (?WorkOrder $record): bool {
                                if (! $record) {
                                    return false;
                                }

                                $productionState = $record->manufacturingOrder?->state;

                                return ! in_array($productionState, [
                                    ManufacturingOrderState::DRAFT,
                                    ManufacturingOrderState::DONE,
                                    ManufacturingOrderState::CANCEL,
                                ], true)
                                    && $record->working_state !== WorkCenterWorkingState::BLOCKED
                                    && $record->is_user_working;
                            })
                            ->action(function (WorkOrder $record, Set $set): void {
                                $record->pending();

                                $record->refresh();
                                $record->manufacturingOrder?->refresh();

                                static::syncWorkOrderDisplayState($set, $record);
                                static::syncManufacturingOrderDisplayState($set, $record->manufacturingOrder);
                            }),
                        Action::make('button_done')
                            ->icon('heroicon-m-check-circle')
                            ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.actions.done.label'))
                            ->color('primary')
                            ->size(Size::Large)
                            ->databaseTransaction()
                            ->visible(function (?WorkOrder $record): bool {
                                if (! $record) {
                                    return false;
                                }

                                $productionState = $record->manufacturingOrder?->state;

                                return ! in_array($productionState, [
                                    ManufacturingOrderState::DRAFT,
                                    ManufacturingOrderState::DONE,
                                    ManufacturingOrderState::CANCEL,
                                ], true)
                                    && $record->working_state !== WorkCenterWorkingState::BLOCKED
                                    && $record->is_user_working;
                            })
                            ->action(function (WorkOrder $record, Set $set): void {
                                $record->finish();

                                $record->refresh();
                                $record->manufacturingOrder?->refresh();

                                static::syncWorkOrderDisplayState($set, $record);
                                static::syncManufacturingOrderDisplayState($set, $record->manufacturingOrder);
                            }),
                    ]),
            ]);
    }

    /**
     * Tooltip telling how much of a component move is reserved against what it needs.
     */
    public static function notReservedTooltip(Move $move): string
    {
        return __('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.to-consume-not-reserved-tooltip', [
            'reserved' => Number::format((float) $move->quantity, maxPrecision: 4),
            'required' => Number::format((float) $move->product_uom_qty, maxPrecision: 4),
            'uom'      => $move->uom?->name,
        ]);
    }

    /**
     * Link to a draft purchase order for the quantity of a component that is short and not on order yet,
     * when the purchases plugin is installed.
     */
    private static function createPurchaseUrl(?Order $order, mixed $moveId): ?string
    {
        $purchase = static::componentPurchase($order, $moveId);

        if (! $purchase || $purchase['to_buy'] <= 0 || static::isMadeInHouse($purchase['move'], $order->company_id)) {
            return null;
        }

        return PurchaseOrderResource::getUrl('create', [
            'product_id' => $purchase['move']->product_id,
            'qty'        => $purchase['to_buy'],
            'origin'     => $order->name,
        ]);
    }

    /**
     * A component with its own bill of material and no vendor is manufactured, not bought.
     */
    private static function isMadeInHouse(Move $move, ?int $companyId): bool
    {
        $hasBillOfMaterial = BillOfMaterial::query()
            ->whereIn('product_id', array_filter([$move->product_id, $move->product->parent_id]))
            ->where(fn (Builder $query) => $query->whereNull('company_id')->orWhere('company_id', $companyId))
            ->exists();

        return $hasBillOfMaterial && ! $move->product->sellers()->exists();
    }

    private static function openPurchaseUrl(?Order $order, mixed $moveId): ?string
    {
        $purchaseOrder = static::componentPurchase($order, $moveId)['lines'][0]->order ?? null;

        return $purchaseOrder && PurchaseOrderResource::canView($purchaseOrder)
            ? PurchaseOrderResource::getUrl('view', ['record' => $purchaseOrder])
            : null;
    }

    private static function openPurchaseTooltip(?Order $order, mixed $moveId): ?string
    {
        $purchase = static::componentPurchase($order, $moveId);

        if (! $purchase || $purchase['lines']->isEmpty()) {
            return null;
        }

        return __('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.actions.on-order', [
            'quantity' => Number::format($purchase['on_order'], maxPrecision: 4),
            'uom'      => $purchase['move']->uom->name,
            'orders'   => $purchase['lines']->pluck('order.name')->unique()->implode(', '),
        ]);
    }

    /**
     * What is on order for a short component and what is left to buy, in the move UoM. Purchases are shared
     * between the components using the same product, first component first.
     *
     * @return array{move: Move, lines: Collection, on_order: float, to_buy: float}|null
     */
    private static function componentPurchase(?Order $order, mixed $moveId): ?array
    {
        if (! $order || blank($moveId) || ! Package::isPluginInstalled('purchases')) {
            return null;
        }

        $move = Move::query()->where('raw_material_order_id', $order->id)->find($moveId);

        $shortage = $move?->shortageQuantity() ?? 0;

        if ($shortage <= 0) {
            return null;
        }

        $purchaser = app(ProcurementPurchaser::class);

        $lines = $purchaser->openLines($order->name, [$move->product_id], $order->company_id);

        if ($lines->isEmpty()) {
            return ['move' => $move, 'lines' => $lines, 'on_order' => 0.0, 'to_buy' => $shortage];
        }

        $productUom = $move->product->uom;

        $onOrder = (float) $lines->sum(fn ($line) => $purchaser->openQuantity($line));

        $neededBefore = Move::query()
            ->where('raw_material_order_id', $order->id)
            ->where('product_id', $move->product_id)
            ->where('id', '<', $move->id)
            ->get()
            ->sum(fn (Move $sibling) => $sibling->uom->computeQuantity($sibling->shortageQuantity(), $productUom, round: false));

        $toBuy = $move->uom->computeQuantity($shortage, $productUom, round: false) - max($onOrder - $neededBefore, 0);

        return [
            'move'     => $move,
            'lines'    => $lines,
            'on_order' => $productUom->computeQuantity($onOrder, $move->uom, roundingMethod: 'HALF-UP'),
            'to_buy'   => $productUom->computeQuantity(max($toBuy, 0), $move->uom, roundingMethod: 'HALF-UP'),
        ];
    }

    /**
     * The component move when it is short and no open manufacturing order was already
     * created for it from this order.
     */
    private static function shortageToManufacture(?Order $order, mixed $moveId): ?Move
    {
        if (! $order || blank($moveId) || ! ManufacturingOrderResource::canCreate()) {
            return null;
        }

        $move = Move::query()->where('raw_material_order_id', $order->id)->find($moveId);

        if (! $move || $move->shortageQuantity() <= 0) {
            return null;
        }

        $alreadyOrdered = Order::query()
            ->where('origin', $order->name)
            ->where('product_id', $move->product_id)
            ->where('company_id', $order->company_id)
            ->whereNotIn('state', [ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL])
            ->exists();

        return $alreadyOrdered ? null : $move;
    }

    private static function componentBillOfMaterialId(?Order $order, mixed $productId): ?int
    {
        $product = Product::query()->withTrashed()->find($productId);

        return $product ? BillOfMaterial::defaultIdFor($product, $order?->company_id) : null;
    }

    private static function shortageIcon(string $tooltip): ?Htmlable
    {
        return \Filament\Support\generate_icon_html(
            'heroicon-o-exclamation-triangle',
            null,
            (new ComponentAttributeBag)
                ->color(IconComponent::class, 'warning')
                ->class(['fi-text-color-600'])
                ->merge([
                    'style'         => 'color: var(--text)',
                    'x-tooltip.raw' => $tooltip,
                ], escape: false),
        );
    }

    private static function syncWorkOrderDisplayState(Set $set, WorkOrder $workOrder): void
    {
        $set('state', $workOrder->state?->value);
        $set('started_at', $workOrder->started_at);
        $set('finished_at', $workOrder->finished_at);
        $set('duration', (float) ($workOrder->duration ?: 0));
        $set('quantity_remaining', (float) $workOrder->quantity_remaining);
        $set('display_product', $workOrder->product?->name ?? '—');
    }

    private static function syncManufacturingOrderDisplayState(Set $set, ?Order $order): void
    {
        if (! $order) {
            return;
        }

        $set('../../state', $order->state?->value);
        $set('../../started_at', $order->started_at);
        $set('../../finished_at', $order->finished_at);
        $set('../../deadline_at', $order->deadline_at);
        $set('../../quantity_producing', (float) ($order->quantity_producing ?: 0));
        $set('../../reservation_state', $order->reservation_state?->value);
    }

    /**
     * @return array<int, array{product: ?string, to: ?string, to_produce: string, uom: ?string}>
     */
    private static function getByproductsPreviewRows(Get $get, ?Order $record): array
    {
        return static::buildByproductsPreviewRows(
            $get('bill_of_material_id') ? (int) $get('bill_of_material_id') : null,
            (float) ($get('quantity') ?: 0),
            $get('destination_location_id') ? (int) $get('destination_location_id') : null,
            $record,
        );
    }

    /**
     * Rows for the by-products table: the real moves once the order has left draft,
     * otherwise a preview scaled from the selected bill of material.
     *
     * @return array<int, array{product: ?string, to: ?string, to_produce: string, uom: ?string}>
     */
    public static function buildByproductsPreviewRows(?int $billOfMaterialId, float $quantity, ?int $destinationLocationId = null, ?Order $record = null): array
    {
        if ($record && $record->state !== ManufacturingOrderState::DRAFT) {
            return $record->finishedMoves
                ->filter(fn ($move) => $move->byproduct_id)
                ->map(fn ($move): array => [
                    'product'    => $move->product?->name,
                    'to'         => $move->destinationLocation?->full_name,
                    'to_produce' => number_format((float) $move->product_uom_qty, 4, '.', ''),
                    'uom'        => $move->uom?->name,
                ])
                ->values()
                ->all();
        }

        $billOfMaterial = $billOfMaterialId ? BillOfMaterial::query()->withTrashed()->find($billOfMaterialId) : null;

        if (! $billOfMaterial) {
            return [];
        }

        $quantityMultiplier = $billOfMaterial->getQuantityMultiplier($quantity);

        $destination = $destinationLocationId ? Location::query()->withTrashed()->find($destinationLocationId)?->full_name : null;

        return $billOfMaterial->byproducts()
            ->with(['product', 'uom'])
            ->get()
            ->map(fn ($byproduct): array => [
                'product'    => $byproduct->product?->name,
                'to'         => $destination,
                'to_produce' => number_format(round((float) $byproduct->quantity * $quantityMultiplier, 4), 4, '.', ''),
                'uom'        => $byproduct->uom?->name,
            ])
            ->values()
            ->all();
    }

    private static function getActualByproductsRepeater(): Repeater
    {
        return Repeater::make('actual_byproducts')
            ->hiddenLabel()
            ->defaultItems(0)
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->compact()
            ->visible(fn (Get $get, ?Order $record): bool => static::isEditingActualQuantities($get, $record))
            ->afterStateHydrated(function (Repeater $component, Get $get, ?Order $record): void {
                if (filled($component->getState())) {
                    return;
                }

                $billOfMaterial = BillOfMaterial::query()->withTrashed()->find($get('bill_of_material_id'));

                if ($billOfMaterial) {
                    $component->state(static::getActualByproductsState($billOfMaterial, (float) ($get('quantity') ?: 0), $record));
                }
            })
            ->table([
                RepeaterTableColumn::make('product')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.product')),
                RepeaterTableColumn::make('to_produce')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.to-produce')),
                RepeaterTableColumn::make('uom')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.uom')),
            ])
            ->schema([
                Hidden::make('byproduct_id'),
                Hidden::make('is_quantity_typed')
                    ->dehydrated(false),
                TextEntry::make('product')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.product')),
                TextInput::make('to_produce')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.to-produce'))
                    ->numeric()
                    ->minValue(0)
                    ->step('0.0001')
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set) => $set('is_quantity_typed', true))
                    ->disabled(fn ($livewire): bool => static::isWeighingLocked($livewire->record ?? null))
                    ->required(),
                TextEntry::make('uom')
                    ->label(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.columns.uom'))
                    ->placeholder('—'),
            ]);
    }

    /**
     * By-product rows the user can weigh in: the order's own by-product moves when they exist,
     * otherwise the bill of material ratio as a starting value.
     *
     * @return array<string, array{byproduct_id: int, product: ?string, to_produce: float, uom: ?string}>
     */
    private static function getActualByproductsState(BillOfMaterial $billOfMaterial, float $quantity, ?Order $record = null): array
    {
        $existingMoves = $record?->finishedMoves->whereNotNull('byproduct_id')->keyBy('byproduct_id') ?? collect();

        $quantityMultiplier = $billOfMaterial->getQuantityMultiplier($quantity);

        return $billOfMaterial->byproducts()
            ->with(['product', 'uom'])
            ->get()
            ->mapWithKeys(fn ($byproduct): array => ["byproduct-{$byproduct->id}" => [
                'byproduct_id' => $byproduct->id,
                'product'      => $byproduct->product?->name,
                'to_produce'   => round((float) ($existingMoves->get($byproduct->id)?->product_uom_qty ?? $byproduct->quantity * $quantityMultiplier), 4),
                'uom'          => $byproduct->uom?->name,
            ]])
            ->all();
    }

    /**
     * Rescale the components and by-products of a draft actual-quantity order to a new output quantity, both given in
     * the bill of material UoM. Rows typed by the user keep their number: they were typed on this screen, or no longer
     * match the recipe at the previous quantity.
     */
    private static function rescaleActualQuantities(
        Set $set,
        Get $get,
        ?Order $record,
        BillOfMaterial $billOfMaterial,
        float $previousQuantity,
        float $quantity,
    ): void {
        if (! static::isEditingActualQuantities($get, $record) || static::isWeighingLocked($record)) {
            return;
        }

        $previousMultiplier = $billOfMaterial->getQuantityMultiplier($previousQuantity);
        $multiplier = $billOfMaterial->getQuantityMultiplier($quantity);

        $followsRecipe = fn (array $row, string $field, float $recipeQuantity): bool => empty($row['is_quantity_typed'])
            && round(abs((float) ($row[$field] ?? 0) - round($recipeQuantity * $previousMultiplier, 4)), 4) <= 0.0001;

        $bomLinesById = $billOfMaterial->lines()->get()->keyBy('id');

        foreach ($get('rawMaterialMoves') ?? [] as $key => $move) {
            $line = $bomLinesById->get($move['bom_line_id'] ?? null);

            if (
                $line
                && (int) $move['product_id'] === $line->product_id
                && (int) $move['uom_id'] === $line->uom_id
                && $followsRecipe($move, 'product_uom_qty', (float) $line->quantity)
            ) {
                $set("rawMaterialMoves.{$key}.product_uom_qty", round((float) $line->quantity * $multiplier, 4));
            }
        }

        $byproductsById = $billOfMaterial->byproducts()->get()->keyBy('id');

        foreach ($get('actual_byproducts') ?? [] as $key => $row) {
            $byproduct = $byproductsById->get($row['byproduct_id'] ?? null);

            if ($byproduct && $followsRecipe($row, 'to_produce', (float) $byproduct->quantity)) {
                $set("actual_byproducts.{$key}.to_produce", round((float) $byproduct->quantity * $multiplier, 4));
            }
        }
    }

    private static function usesActualQuantity(Get $get): bool
    {
        $billOfMaterialId = $get('bill_of_material_id');

        return filled($billOfMaterialId)
            && (bool) BillOfMaterial::query()->withTrashed()->whereKey($billOfMaterialId)->value('uses_actual_quantity');
    }

    /**
     * Components and work orders of a done or canceled order are read-only.
     */
    private static function isClosed(?Order $record): bool
    {
        return in_array($record?->state, [ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL], true);
    }

    /**
     * Weighed numbers of a milling order are read-only once both supervisors approved, and while draft also without the fill permission.
     */
    public static function isWeighingLocked(?Order $record): bool
    {
        return (bool) $record?->needsWeighingApproval()
            && ($record->isWeighingApproved()
                || ($record->state === ManufacturingOrderState::DRAFT && ! Auth::user()?->can('fillWeighing', Order::class)));
    }

    private static function isEditingActualQuantities(Get $get, ?Order $record): bool
    {
        return (! $record || $record->state === ManufacturingOrderState::DRAFT)
            && static::usesActualQuantity($get);
    }

    private static function sumComponentQuantity(Get $get): float
    {
        return (float) collect($get('rawMaterialMoves') ?? [])
            ->sum(fn (array $move): float => static::toOrderCommonUom($get, (float) ($move['product_uom_qty'] ?? 0), $move['uom_id'] ?? null));
    }

    private static function toOrderCommonUom(Get $get, float $quantity, mixed $uomId): float
    {
        return Order::toCommonUom($quantity, static::findUom($uomId), static::orderCommonUom($get));
    }

    private static function orderCommonUom(Get $get): ?UOM
    {
        return Order::commonUom(static::findUom($get('uom_id')));
    }

    private static function findUom(mixed $uomId): ?UOM
    {
        return $uomId ? UOM::query()->withTrashed()->find($uomId) : null;
    }

    /**
     * Weighed output (main product plus by-products) may not exceed the weighed components, compared in one unit.
     */
    private static function actualOutputWithinInputRule(Get $get): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            if (! static::usesActualQuantity($get)) {
                return;
            }

            $input = static::sumComponentQuantity($get);

            $byproductUoms = BillOfMaterialByproduct::query()
                ->where('bill_of_material_id', $get('bill_of_material_id'))
                ->pluck('uom_id', 'id');

            $output = static::toOrderCommonUom($get, (float) $value, $get('uom_id'))
                + (float) collect($get('actual_byproducts') ?? [])
                    ->sum(fn (array $row): float => static::toOrderCommonUom($get, (float) ($row['to_produce'] ?? 0), $byproductUoms->get($row['byproduct_id'] ?? null)));

            if (round($output - $input, 4) > 0) {
                $fail(Order::outputExceedsInputMessage($output, $input, static::orderCommonUom($get)));
            }
        };
    }

    private static function getComponentRepeaterState(BillOfMaterial $billOfMaterial, float $quantity): array
    {
        $quantityMultiplier = $billOfMaterial->getQuantityMultiplier($quantity);

        if ($billOfMaterial->operation_type_id) {
            $operationType = OperationType::withoutGlobalScope(CompanyScope::class)->withTrashed()->find($billOfMaterial->operation_type_id);
        } else {
            $operationType = OperationType::query()->withTrashed()->where('type', 'manufacture')->where('company_id', $billOfMaterial->company_id ?? current_company_id())->first();
        }

        return $billOfMaterial->lines()
            ->with(['product', 'uom'])
            ->orderBy('sort')
            ->get()
            ->map(fn (BillOfMaterialLine $line): array => [
                'bom_line_id'        => $line->id,
                'product_id'         => $line->product_id,
                'uom_id'             => $line->uom_id,
                'product_uom_qty'    => round((float) $line->quantity * $quantityMultiplier, 4),
                'operation_type_id'  => $operationType?->id,
                'source_location_id' => $operationType?->source_location_id,
                'display_from'       => $operationType?->sourceLocation?->full_name ?? '—',
                'display_forecast'   => '—',
            ])
            ->values()
            ->all();
    }

    private static function getWorkOrderRepeaterState(BillOfMaterial $billOfMaterial, ?Product $product, float $quantity): array
    {
        $product ??= $billOfMaterial->product;

        return $billOfMaterial->operations()
            ->with(['workCenter'])
            ->orderBy('sort')
            ->get()
            ->map(fn (Operation $operation): array => [
                'operation_id'              => $operation->id,
                'name'                      => $operation->name,
                'work_center_id'            => $operation->work_center_id,
                'product_id'                => $product?->id,
                'expected_duration'         => format_float_time($operation->getExpectedDuration($product, $quantity), 'minutes'),
                'duration'                  => 0,
                'quantity_remaining'        => round($quantity, 4),
                'display_product'           => $product?->name ?? '—',
            ])
            ->values()
            ->all();
    }

    private static function getDefaultUomId(): ?int
    {
        return UOM::query()
            ->where('name', 'Units')
            ->value('id')
            ?? UOM::query()->value('id');
    }

    private static function applyQuantityProducingDefaults(
        Set $set,
        ?BillOfMaterial $billOfMaterial,
        ?Product $product,
        float $quantityProducing,
        ?int $uomId,
        array $rawMaterialMoves,
        array $workOrders,
    ): void {
        if (! $billOfMaterial || $billOfMaterial->uses_actual_quantity) {
            return;
        }

        $effectiveQuantity = static::convertOrderQuantityToBillOfMaterialUom(
            $billOfMaterial,
            $quantityProducing,
            $uomId,
        );

        $quantityMultiplier = $billOfMaterial->getQuantityMultiplier($effectiveQuantity);
        $bomLinesById = $billOfMaterial->lines()->get()->keyBy('id');
        $operationsById = $billOfMaterial->operations()->with(['workCenter'])->get()->keyBy('id');

        $updatedMoves = [];

        foreach ($rawMaterialMoves as $key => $move) {
            $bomLineId = $move['bom_line_id'] ?? null;

            if ($bomLineId && $bomLinesById->has($bomLineId)) {
                $move['quantity'] = round((float) $bomLinesById->get($bomLineId)->quantity * $quantityMultiplier, 4);
            }

            $updatedMoves[$key] = $move;
        }

        $set('rawMaterialMoves', $updatedMoves);

        $updatedWorkOrders = [];

        foreach ($workOrders as $key => $workOrder) {
            $operationId = $workOrder['operation_id'] ?? null;

            if ($operationId && $operationsById->has($operationId)) {
                $operation = $operationsById->get($operationId);
                $workOrder['expected_duration'] = format_float_time($operation->getExpectedDuration($product, $effectiveQuantity), 'minutes');
            }

            $workOrder['quantity_remaining'] = round($effectiveQuantity, 4);
            $updatedWorkOrders[$key] = $workOrder;
        }

        $set('workOrders', $updatedWorkOrders);
    }

    private static function convertOrderQuantityToBillOfMaterialUom(BillOfMaterial $billOfMaterial, float $quantity, ?int $uomId): float
    {
        if (! $uomId || ! $billOfMaterial->uom_id || $uomId === $billOfMaterial->uom_id) {
            return $quantity;
        }

        $selectedUom = UOM::query()->withTrashed()->find($uomId);

        if (! $selectedUom || ! $billOfMaterial->uom) {
            return $quantity;
        }

        return (float) $selectedUom->computeQuantity($quantity, $billOfMaterial->uom, roundingMethod: 'HALF-UP');
    }
}
