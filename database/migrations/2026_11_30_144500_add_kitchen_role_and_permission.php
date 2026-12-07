<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('permission_roles')) {
            return;
        }

        $now = now();

        // 1. Ensure KITCHEN role exists
        $kitchenRole = DB::table('roles')->where('code', 'KITCHEN')->first();
        if (!$kitchenRole) {
            $kitchenRoleId = DB::table('roles')->insertGetId([
                'name'        => 'Kitchen',
                'code'        => 'KITCHEN',
                'description' => 'Manages in-room dining orders, kitchen preparation queue, and menu availability.',
                'status'      => 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        } else {
            $kitchenRoleId = $kitchenRole->id;
        }

        // 2. Ensure Kitchen.View permission exists
        $kitchenPerm = DB::table('permissions')->where('name', 'Kitchen.View')->first();
        if (!$kitchenPerm) {
            $kitchenPermId = DB::table('permissions')->insertGetId([
                'name'          => 'Kitchen.View',
                'group'         => 'kitchen_management',
                'is_menu_web'   => 1,
                'web_route_key' => '/kitchen',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        } else {
            $kitchenPermId = $kitchenPerm->id;
        }

        // 3. Assign Kitchen.View to KITCHEN, ADMIN, and MANAGER roles
        $targetRoleIds = DB::table('roles')
            ->whereIn('code', ['KITCHEN', 'ADMIN', 'MANAGER'])
            ->pluck('id')
            ->push($kitchenRoleId)
            ->unique();

        foreach ($targetRoleIds as $roleId) {
            $exists = DB::table('permission_roles')
                ->where('role_id', $roleId)
                ->where('permission_id', $kitchenPermId)
                ->exists();

            if (!$exists) {
                DB::table('permission_roles')->insert([
                    'role_id'       => $roleId,
                    'permission_id' => $kitchenPermId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('permission_roles')) {
            return;
        }

        $perm = DB::table('permissions')->where('name', 'Kitchen.View')->first();
        if ($perm) {
            DB::table('permission_roles')->where('permission_id', $perm->id)->delete();
            DB::table('permissions')->where('id', $perm->id)->delete();
        }

        DB::table('roles')->where('code', 'KITCHEN')->delete();
    }
};
