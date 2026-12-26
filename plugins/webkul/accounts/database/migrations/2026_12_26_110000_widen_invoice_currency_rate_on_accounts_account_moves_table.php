<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts_account_moves', function (Blueprint $table) {
            $table->decimal('invoice_currency_rate', 28, 15)->nullable()->comment('Currency Rate')->change();
        });
    }

    public function down(): void
    {
        Schema::table('accounts_account_moves', function (Blueprint $table) {
            $table->decimal('invoice_currency_rate', 15, 4)->nullable()->comment('Currency Rate')->change();
        });
    }
};
