<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        return response()->json(Role::all());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:100',
            'description' => 'nullable|string',
            'status' => 'nullable',
            'permissions' => 'nullable|array',
        ]);

        $role = Role::create([
            'name' => $validated['name'],
            'code' => $validated['code'],
            'description' => $validated['description'] ?? '',
            'status' => isset($validated['status']) ? (int) $validated['status'] : 1,
        ]);

        if (!empty($validated['permissions']) && is_array($validated['permissions'])) {
            foreach ($validated['permissions'] as $permId) {
                DB::table('permission_roles')->updateOrInsert([
                    'role_id' => $role->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        return response()->json($role, 201);
    }

    public function show($id)
    {
        $role = Role::find($id);
        if (!$role) {
            return response()->json(['message' => 'Role not found'], 404);
        }
        return response()->json($role);
    }

    public function update(Request $request, $id)
    {
        $role = Role::find($id);
        if (!$role) {
            return response()->json(['message' => 'Role not found'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'code' => 'sometimes|required|string|max:100',
            'description' => 'nullable|string',
            'status' => 'nullable',
            'permissions' => 'nullable|array',
        ]);

        $role->update([
            'name' => $validated['name'] ?? $role->name,
            'code' => $validated['code'] ?? $role->code,
            'description' => array_key_exists('description', $validated) ? ($validated['description'] ?? '') : $role->description,
            'status' => isset($validated['status']) ? (int) $validated['status'] : $role->status,
        ]);

        if (array_key_exists('permissions', $validated) && is_array($validated['permissions'])) {
            DB::table('permission_roles')->where('role_id', $role->id)->delete();
            foreach ($validated['permissions'] as $permId) {
                DB::table('permission_roles')->insert([
                    'role_id' => $role->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        return response()->json($role);
    }

    public function destroy($id)
    {
        $role = Role::find($id);
        if (!$role) {
            return response()->json(['message' => 'Role not found'], 404);
        }

        DB::table('permission_roles')->where('role_id', $role->id)->delete();
        $role->delete();
        return response()->json(['message' => 'Role deleted']);
    }
}
