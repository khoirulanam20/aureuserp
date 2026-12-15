<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The column is always added so the link works whichever of the sales and
     * manufacturing plugins is installed first; the foreign key only when the
     * sales table already exists.
     */
    public function up(): void
    {
        if (Schema::hasColumn('manufacturing_orders', 'sale_order_id')) {
            return;
        }

        Schema::table('manufacturing_orders', function (Blueprint $table) {
            $column = $table->foreignId('sale_order_id')->nullable()->index();

            if (Schema::hasTable('sales_orders')) {
                $column->constrained('sales_orders')->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('manufacturing_orders', 'sale_order_id')) {
            return;
        }

        $hasForeignKey = collect(Schema::getForeignKeys('manufacturing_orders'))
            ->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === ['sale_order_id']);

        Schema::table('manufacturing_orders', function (Blueprint $table) use ($hasForeignKey) {
            if ($hasForeignKey) {
                $table->dropForeign(['sale_order_id']);
            }

            $table->dropColumn('sale_order_id');
        });
    }
};
