<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts_account_move_lines', function (Blueprint $table) {
            $table->decimal('price_unit', 20, 8)->nullable()->comment('Price Unit')->change();
        });
    }

    public function down(): void
    {
        Schema::table('accounts_account_move_lines', function (Blueprint $table) {
            $table->decimal('price_unit', 15, 4)->nullable()->comment('Price Unit')->change();
        });
    }
};
