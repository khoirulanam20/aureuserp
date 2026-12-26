<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Quantities are stored with four decimals, but weights were rounded to two: 0.125 kg was consumed as 0.13 kg.
     * Units whose rounding was changed by hand are left as they are.
     */
    public function up(): void
    {
        DB::table('unit_of_measures')
            ->whereIn('category_id', DB::table('unit_of_measure_categories')->where('name', 'Weight')->pluck('id'))
            ->where('rounding', 0.01)
            ->update(['rounding' => 0.0001]);
    }

    /**
     * Data-only fix; nothing to reverse.
     */
    public function down(): void
    {
        //
    }
};
