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

        // 1. Ensure MAINTENANCE role exists
        $maintenanceRole = DB::table('roles')->where('code', 'MAINTENANCE')->first();
        if (!$maintenanceRole) {
            $maintenanceRoleId = DB::table('roles')->insertGetId([
                'name'        => 'Maintenance',
                'code'        => 'MAINTENANCE',
                'description' => 'Handles room repair work orders, equipment issues, and resolving out-of-order rooms.',
                'status'      => 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        } else {
            $maintenanceRoleId = $maintenanceRole->id;
        }

        // 2. Ensure Maintenance.View permission exists
        $maintenancePerm = DB::table('permissions')->where('name', 'Maintenance.View')->first();
        if (!$maintenancePerm) {
            $maintenancePermId = DB::table('permissions')->insertGetId([
                'name'          => 'Maintenance.View',
                'group'         => 'maintenance_management',
                'is_menu_web'   => 1,
                'web_route_key' => '/maintenance',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        } else {
            $maintenancePermId = $maintenancePerm->id;
        }

        // 3. Assign Maintenance.View to MAINTENANCE, ADMIN, and MANAGER roles
        $targetRoleIds = DB::table('roles')
            ->whereIn('code', ['MAINTENANCE', 'ADMIN', 'MANAGER'])
            ->pluck('id')
            ->push($maintenanceRoleId)
            ->unique();

        foreach ($targetRoleIds as $roleId) {
            $exists = DB::table('permission_roles')
                ->where('role_id', $roleId)
                ->where('permission_id', $maintenancePermId)
                ->exists();

            if (!$exists) {
                DB::table('permission_roles')->insert([
                    'role_id'       => $roleId,
                    'permission_id' => $maintenancePermId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('permission_roles')) {
            return;
        }

        $perm = DB::table('permissions')->where('name', 'Maintenance.View')->first();
        if ($perm) {
            DB::table('permission_roles')->where('permission_id', $perm->id)->delete();
            DB::table('permissions')->where('id', $perm->id)->delete();
        }

        DB::table('roles')->where('code', 'MAINTENANCE')->delete();
    }
};
