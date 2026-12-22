<?php

namespace Webkul\Purchase\Services;

use Illuminate\Support\Collection;
use Webkul\Inventory\Enums\RuleAction;
use Webkul\Inventory\Services\ProcurementRunner;
use Webkul\PluginManager\Package;

/**
 * Wraps whichever procurement runner is already bound and handles the "Buy" rules,
 * leaving every other rule (Pull, Manufacture, ...) to the wrapped runner.
 */
class PurchasingProcurementRunner extends ProcurementRunner
{
    public function __construct(protected ProcurementRunner $inner) {}

    protected function dispatch(RuleAction $action, Collection $pairs): void
    {
        if ($action === RuleAction::BUY && Package::isPluginInstalled('purchases')) {
            app(ProcurementPurchaser::class)->buy($pairs);

            return;
        }

        $this->inner->dispatch($action, $pairs);
    }
}
