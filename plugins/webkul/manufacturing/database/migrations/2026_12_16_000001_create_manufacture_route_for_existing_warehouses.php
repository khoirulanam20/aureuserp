<?php

use Illuminate\Database\Migrations\Migration;
use Webkul\Manufacturing\Models\Warehouse;

return new class extends Migration
{
    /**
     * Give warehouses that were set up for manufacturing before the
     * "Manufacture" route existed its rules. Fresh installs get them from the
     * warehouse setup in the seeder.
     */
    public function up(): void
    {
        Warehouse::query()
            ->whereNotNull('manu_type_id')
            ->whereNull('manufacture_pull_id')
            ->get()
            ->each(function (Warehouse $warehouse): void {
                $warehouse->createManufactureToOrderRules();

                $warehouse->saveQuietly();
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
