<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('manufacturing_bills_of_materials', function (Blueprint $table) {
            $table->boolean('uses_actual_quantity')->default(false)->after('consumption');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('manufacturing_bills_of_materials', function (Blueprint $table) {
            if (Schema::hasColumn('manufacturing_bills_of_materials', 'uses_actual_quantity')) {
                $table->dropColumn('uses_actual_quantity');
            }
        });
    }
};
