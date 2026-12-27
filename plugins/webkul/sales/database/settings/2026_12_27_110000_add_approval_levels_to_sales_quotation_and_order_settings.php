<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('sales_quotation_and_orders.enable_order_approval', false);
        $this->migrator->add('sales_quotation_and_orders.approval_levels', []);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('sales_quotation_and_orders.enable_order_approval');
        $this->migrator->deleteIfExists('sales_quotation_and_orders.approval_levels');
    }
};
