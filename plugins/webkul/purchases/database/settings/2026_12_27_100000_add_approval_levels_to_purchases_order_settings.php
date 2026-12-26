<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('purchases_order.approval_levels', []);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('purchases_order.approval_levels');
    }
};
