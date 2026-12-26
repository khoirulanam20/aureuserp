<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->decimal('price_unit', 20, 8)->comment('Price Unit')->default(0)->change();
            $table->decimal('technical_price_unit', 20, 8)->nullable()->comment('Technical Price Unit')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->decimal('price_unit', 15, 4)->comment('Price Unit')->default(0)->change();
            $table->decimal('technical_price_unit', 15, 4)->nullable()->comment('Technical Price Unit')->default(0)->change();
        });
    }
};
