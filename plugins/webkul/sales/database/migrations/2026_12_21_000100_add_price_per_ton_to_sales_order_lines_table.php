<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sales_order_lines', 'price_per_ton')) {
            return;
        }

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->decimal('price_per_ton', 15, 4)->nullable()->comment('Export price per ton')->after('price_unit');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sales_order_lines', 'price_per_ton')) {
            return;
        }

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->dropColumn('price_per_ton');
        });
    }
};
