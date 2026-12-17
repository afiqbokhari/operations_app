<?php

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 1) Create the courier permission group
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            Permission::findOrCreate("courier.{$action}", 'web');
        }

        // 2) Grant courier permissions to existing roles (mirrors RoleAndPermissionSeeder)
        $roleActions = [
            'admin'       => ['view', 'create', 'edit', 'delete'],
            'ops admin'   => ['view', 'create', 'edit', 'delete'],
            'ops_admin'   => ['view', 'create', 'edit', 'delete'],
            'ops user'    => ['view', 'create', 'edit'],
            'ops_user'    => ['view', 'create', 'edit'],
            'ops recep'   => ['view', 'create', 'edit'],
            'staff'       => ['view', 'create', 'edit'],
            'bd user'     => ['view'],
            'cofreth hk'  => ['view'],
            'cofreth fm'  => ['view'],
            'legal'       => ['view'],
            'finance'     => ['view'],
        ];

        foreach ($roleActions as $roleName => $actions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo(array_map(fn ($action) => "courier.{$action}", $actions));
            }
        }

        // 3) Rename the generic "Front Desk" menu to "Collection" (incoming mail)
        $collection = Menu::where('module', 'front_desk')
            ->where('route_name', 'front-desk.mail.index')
            ->first();
        if ($collection) {
            $collection->update([
                'label' => 'Collection',
                'order' => 2,
            ]);
        }

        // 4) Add the Courier menu if it does not exist yet
        Menu::firstOrCreate(
            [
                'module' => 'front_desk',
                'route_name' => 'front-desk.courier.index',
            ],
            [
                'label' => 'Courier',
                'parent_id' => null,
                'order' => 3,
                'permission' => 'courier',
                'is_active' => true,
            ]
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Menu::where('module', 'front_desk')
            ->where('route_name', 'front-desk.courier.index')
            ->delete();

        $collection = Menu::where('module', 'front_desk')
            ->where('route_name', 'front-desk.mail.index')
            ->first();
        if ($collection) {
            $collection->update(['label' => 'Front Desk']);
        }

        $courierPermissionIds = Permission::where('name', 'like', 'courier.%')
            ->where('guard_name', 'web')
            ->pluck('id')
            ->all();

        if (!empty($courierPermissionIds)) {
            foreach (Role::where('guard_name', 'web')->get() as $role) {
                $role->permissions()->detach($courierPermissionIds);
            }
            Permission::whereIn('id', $courierPermissionIds)->delete();
        }
    }
};
