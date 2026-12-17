<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Webkul\Manufacturing\Services\LotNumberService;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sequences') || ! Schema::hasTable('companies') || ! Schema::hasTable('products_categories')) {
            return;
        }

        LotNumberService::ensureSequencesForAllCompanies();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
