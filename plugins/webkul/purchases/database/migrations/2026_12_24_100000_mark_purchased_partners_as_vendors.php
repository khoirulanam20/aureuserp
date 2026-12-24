<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Vendors created from the order form never got a supplier rank, so the vendor dropdowns would hide them.
     * Staff partners stay out, even when an order picked one by mistake.
     */
    public function up(): void
    {
        DB::table('partners_partners')
            ->where(fn ($query) => $query->whereNull('supplier_rank')->orWhere('supplier_rank', '<=', 0))
            ->whereNull('user_id')
            ->where(fn ($query) => $query->whereNull('sub_type')->orWhere('sub_type', '!=', 'employee'))
            ->where(fn ($query) => $query
                ->whereIn('id', DB::table('purchases_orders')->select('partner_id')->whereNotNull('partner_id'))
                ->orWhereIn('id', DB::table('purchases_requisitions')->select('partner_id')->whereNotNull('partner_id'))
                ->orWhereIn('id', DB::table('products_product_suppliers')->select('partner_id')->whereNotNull('partner_id')))
            ->update(['supplier_rank' => 1]);
    }

    /**
     * Nothing to reverse: the previous ranks are not known.
     */
    public function down(): void {}
};
