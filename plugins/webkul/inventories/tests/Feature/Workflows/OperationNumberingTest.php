<?php

use Webkul\Inventory\Enums\OperationState;
use Webkul\Inventory\Facades\Inventory;
use Webkul\Inventory\Models\Operation;
use Webkul\Inventory\Models\OperationType;
use Webkul\Support\Models\Sequence;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../Helpers/InventoryHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');

    InventoryHelper::actingAsAdmin();

    $this->warehouse = InventoryHelper::warehouse();
    $this->product = InventoryHelper::product();
});

function nextTransferNumber(int $operationTypeId): int
{
    return (int) Sequence::query()
        ->where('scope_type', (new OperationType)->getMorphClass())
        ->where('scope_id', $operationTypeId)
        ->value('next_number') ?: 1;
}

function transferNumber(Operation $operation): int
{
    return (int) substr($operation->refresh()->name, -5);
}

function newTransfer(int $operationTypeId, array $attributes = []): Operation
{
    $type = OperationType::query()->findOrFail($operationTypeId);

    return Operation::create([
        'operation_type_id'       => $type->id,
        'source_location_id'      => $type->source_location_id,
        'destination_location_id' => $type->destination_location_id,
        'scheduled_at'            => now(),
        'company_id'              => InventoryHelper::company()->id,
        ...$attributes,
    ]);
}

function newTransferPrefix(int $operationTypeId): string
{
    return Sequence::query()
        ->where('scope_type', (new OperationType)->getMorphClass())
        ->where('scope_id', $operationTypeId)
        ->value('prefix');
}

it('numbers new transfers one after another, per operation type', function () {
    foreach ([$this->warehouse->in_type_id, $this->warehouse->out_type_id] as $typeId) {
        $first = nextTransferNumber($typeId);

        $numbers = array_map(fn () => transferNumber(newTransfer($typeId)), range(1, 3));

        expect($numbers)->toBe([$first, $first + 1, $first + 2])
            ->and(nextTransferNumber($typeId))->toBe($first + 3);
    }
});

it('keeps the number when a transfer is saved again', function () {
    $transfer = newTransfer($this->warehouse->in_type_id);
    $name = $transfer->name;
    $next = nextTransferNumber($this->warehouse->in_type_id);

    $transfer->update(['origin' => 'PO/00001']);
    $transfer->refresh()->update(['origin' => 'PO/00002']);

    expect($transfer->refresh()->name)->toBe($name)
        ->and(nextTransferNumber($this->warehouse->in_type_id))->toBe($next);
});

it('takes one number of the new type when the type changes', function () {
    $transfer = newTransfer($this->warehouse->in_type_id);
    $next = nextTransferNumber($this->warehouse->out_type_id);

    $transfer->update(['operation_type_id' => $this->warehouse->out_type_id]);

    expect(transferNumber($transfer))->toBe($next)
        ->and($transfer->name)->toBe(newTransferPrefix($this->warehouse->out_type_id).str_pad((string) $next, 5, '0', STR_PAD_LEFT))
        ->and(nextTransferNumber($this->warehouse->out_type_id))->toBe($next + 1);
});

it('keeps the number of a done transfer when the type changes', function () {
    $transfer = newTransfer($this->warehouse->in_type_id);
    $name = $transfer->name;

    Operation::query()->whereKey($transfer->id)->update(['state' => OperationState::DONE]);

    $transfer->refresh()->update(['operation_type_id' => $this->warehouse->out_type_id]);

    expect($transfer->refresh()->name)->toBe($name);
});

it('gives a backorder and a return the next number instead of a copied one', function () {
    InventoryHelper::stockUp($this->product, $this->warehouse->lotStockLocation, 10);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 10]]);

    Inventory::confirmTransfer($delivery);
    InventoryHelper::pick($delivery->refresh()->moves->first(), 4);
    Inventory::completeTransfer($delivery->refresh());

    $backorder = InventoryHelper::backorderOf($delivery);

    expect(transferNumber($backorder))->toBe(transferNumber($delivery) + 1)
        ->and($backorder->name)->toStartWith(newTransferPrefix($delivery->operation_type_id));

    $return = Inventory::createReturn($delivery->refresh(), [$delivery->moves->first()->id => 3]);

    expect($return->refresh()->name)->toStartWith(newTransferPrefix($return->operation_type_id))
        ->and(Operation::query()->where('name', $return->name)->count())->toBe(1)
        ->and(nextTransferNumber($return->operation_type_id))->toBe(transferNumber($return) + 1);
});
