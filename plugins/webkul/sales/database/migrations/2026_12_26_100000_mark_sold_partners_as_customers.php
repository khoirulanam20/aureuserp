<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Customers created from the quotation form or the CRM never got a customer rank, so the customer dropdown would hide them.
     * Staff and the companies themselves stay out, even when an order picked one by mistake. A partner's user_id is its
     * salesperson, so staff is recognised by the users table and the employee type instead.
     */
    public function up(): void
    {
        DB::table('partners_partners')
            ->where(fn ($query) => $query->whereNull('customer_rank')->orWhere('customer_rank', '<=', 0))
            ->where(fn ($query) => $query->whereNull('sub_type')->orWhere('sub_type', '!=', 'employee'))
            ->whereNotIn('id', DB::table('users')->select('partner_id')->whereNotNull('partner_id'))
            ->whereNotIn('id', DB::table('companies')->select('partner_id')->whereNotNull('partner_id'))
            ->whereIn('id', DB::table('sales_orders')->select('partner_id')->whereNotNull('partner_id'))
            ->update(['customer_rank' => 1]);
    }

    /**
     * Nothing to reverse: the previous ranks are not known.
     */
    public function down(): void {}
};
