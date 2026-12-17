<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('manufacturing_operation.max_total_loss_percent', 25.0);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('manufacturing_operation.max_total_loss_percent');
    }
};
