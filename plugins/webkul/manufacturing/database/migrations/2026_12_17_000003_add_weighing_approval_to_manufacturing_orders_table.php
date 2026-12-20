<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $permissions = [
        'fill_weighing_manufacturing_manufacturing::order',
        'approve_weighing_milling_manufacturing_manufacturing::order',
        'approve_weighing_raw_material_manufacturing_manufacturing::order',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('manufacturing_orders', function (Blueprint $table) {
            foreach (['milling', 'raw_material'] as $slot) {
                $table->foreignId("{$slot}_approved_by")->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp("{$slot}_approved_at")->nullable();
            }
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissions = collect($this->permissions)
            ->map(fn (string $name): Permission => Permission::findOrCreate($name, 'web'));

        Role::query()->where('is_default', true)->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permissions));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('manufacturing_orders', function (Blueprint $table) {
            foreach (['milling', 'raw_material'] as $slot) {
                if (Schema::hasColumn('manufacturing_orders', "{$slot}_approved_by")) {
                    $table->dropConstrainedForeignId("{$slot}_approved_by");
                    $table->dropColumn("{$slot}_approved_at");
                }
            }
        });
    }
};
