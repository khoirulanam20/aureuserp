<?php

use Filament\Actions\Action;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Manufacturing\Enums\WorkOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\ViewManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Schemas\ManufacturingOrderForm;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Models\WorkOrder;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');
    TestBootstrapHelper::ensurePluginInstalled('manufacturing');

    foreach (['inventories', 'manufacturing'] as $plugin) {
        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    FilamentHelper::actingAs([
        'view_any_manufacturing_order',
        'view_manufacturing_order',
        'update_manufacturing_order',
    ]);

    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;

    $this->finished = ManufacturingHelper::product();
    $this->component = ManufacturingHelper::product();

    $this->bom = ManufacturingHelper::bom($this->finished, [[$this->component, 2]]);
});

/**
 * @return array{0: Order, 1: WorkOrder}
 */
function checkAvailabilityOrder(object $test, float $componentStock, bool $confirm = true): array
{
    InventoryHelper::stockUp($test->component, $test->stock, $componentStock);

    $order = ManufacturingHelper::order($test->warehouse, $test->finished, $test->bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    if ($confirm) {
        ManufacturingHelper::confirm($order);
    }

    return [$order->refresh(), $workOrder->refresh()];
}

dataset('manufacturing order pages', [
    'edit' => [EditManufacturingOrder::class],
    'view' => [ViewManufacturingOrder::class],
]);

it('places check availability between confirm and plan in the header', function (string $page) {
    [$order] = checkAvailabilityOrder($this, 4);

    $livewire = Livewire::test($page, ['record' => $order->getRouteKey()])->instance();

    $names = collect((fn () => $this->getHeaderActions())->call($livewire))
        ->filter(fn ($action) => $action instanceof Action)
        ->map(fn (Action $action) => $action->getName())
        ->values()
        ->all();

    $confirm = array_search('confirm', $names, true);

    expect($names[$confirm + 1] ?? null)->toBe('check_availability')
        ->and($names[$confirm + 2] ?? null)->toBe('plan');
})->with('manufacturing order pages');

it('hides check availability on a draft manufacturing order', function (string $page) {
    [$order] = checkAvailabilityOrder($this, 4, confirm: false);

    Livewire::test($page, ['record' => $order->getRouteKey()])
        ->assertActionHidden('check_availability');
})->with('manufacturing order pages');

it('hides check availability when every component is already reserved', function (string $page) {
    [$order, $workOrder] = checkAvailabilityOrder($this, 10);

    expect($workOrder->state)->toBe(WorkOrderState::READY);

    Livewire::test($page, ['record' => $order->getRouteKey()])
        ->assertActionHidden('check_availability');
})->with('manufacturing order pages');

it('shows check availability and flags the to consume quantity while components are short', function (string $page) {
    [$order, $workOrder] = checkAvailabilityOrder($this, 4);

    $componentMove = $order->rawMaterialMoves()->first();

    expect($workOrder->state)->toBe(WorkOrderState::WAITING)
        ->and($componentMove->isAwaitingReservation())->toBeTrue();

    Livewire::test($page, ['record' => $order->getRouteKey()])
        ->assertActionVisible('check_availability')
        ->assertSee(ManufacturingOrderForm::notReservedTooltip($componentMove));
})->with('manufacturing order pages');

it('reserves restocked components, readies the work order and clears the flag when clicked', function (string $page) {
    [$order, $workOrder] = checkAvailabilityOrder($this, 4);

    $shortTooltip = ManufacturingOrderForm::notReservedTooltip($order->rawMaterialMoves()->first());

    InventoryHelper::stockUp($this->component, $this->stock, 6);

    Livewire::test($page, ['record' => $order->getRouteKey()])
        ->callAction('check_availability')
        ->assertNotified(__('manufacturing::filament/clusters/operations/actions/check-availability.notification.success.title'));

    $componentMove = $order->refresh()->rawMaterialMoves()->first();

    expect($componentMove->state)->toBe(MoveState::ASSIGNED)
        ->and($componentMove->isAwaitingReservation())->toBeFalse()
        ->and($workOrder->refresh()->state)->toBe(WorkOrderState::READY);

    Livewire::test($page, ['record' => $order->getRouteKey()])
        ->assertActionHidden('check_availability')
        ->assertDontSee($shortTooltip);
})->with('manufacturing order pages');

it('translates the check availability label and the not reserved tooltip in every supported language', function (string $locale) {
    App::setLocale($locale);

    $keys = [
        'manufacturing::filament/clusters/operations/actions/check-availability.label',
        'manufacturing::filament/clusters/operations/actions/check-availability.notification.success.title',
        'manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.components.columns.to-consume-not-reserved-tooltip',
    ];

    foreach ($keys as $key) {
        expect(trans($key, [], $locale))->not->toBe($key);
    }

    expect(trans($keys[2], ['reserved' => '4', 'required' => '10', 'uom' => 'kg'], $locale))
        ->toContain('4')
        ->toContain('10')
        ->toContain('kg');
})->with(['en', 'ar', 'es', 'fr', 'pt_BR']);
