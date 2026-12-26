<?php

use Illuminate\Database\Migrations\Migration;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Manufacturing\Models\Move;

return new class extends Migration
{
    /**
     * Relink open deliveries that lost their manufacturing order when it was edited as a draft.
     * Stock is not reserved here: "Check Availability" on the delivery does that.
     */
    public function up(): void
    {
        Move::query()
            ->whereNotNull('created_order_id')
            ->whereNotIn('state', [MoveState::DONE, MoveState::CANCELED])
            ->whereDoesntHave('moveOrigins')
            ->with('createdOrder')
            ->get()
            ->pluck('createdOrder')
            ->filter()
            ->unique('id')
            ->each->chainFinishedMovesToDestinations();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
