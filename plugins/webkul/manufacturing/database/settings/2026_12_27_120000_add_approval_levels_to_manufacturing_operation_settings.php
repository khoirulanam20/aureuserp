<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('manufacturing_operation.enable_order_approval', false);
        $this->migrator->add('manufacturing_operation.approval_levels', []);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('manufacturing_operation.enable_order_approval');
        $this->migrator->deleteIfExists('manufacturing_operation.approval_levels');
    }
};
