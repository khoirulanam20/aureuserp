<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->decimal('currency_rate', 20, 10)->nullable()->default(0)->comment('Currency Rate')->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->decimal('currency_rate', 15, 4)->nullable()->default(0)->comment('Currency Rate')->change();
        });
    }
};
