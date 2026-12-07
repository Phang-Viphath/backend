<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckPermission
{
    /**
     * Enforce RBAC permissions on protected admin API routes.
     * Usage: ->middleware('permission:Kitchen.View') or ->middleware('permission:Maintenance.View,Housekeeping.View')
     */
    public function handle(Request $request, Closure $next, string ...$requiredPermissions)
    {
        $user = auth('api')->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Super Admin / Admin role bypasses granular permission checks
        $isAdmin = DB::table('roles as r')
            ->join('user_role as ur', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)
            ->where(function ($q) {
                $q->where('r.code', 'ADMIN')
                  ->orWhereRaw('LOWER(r.name) IN (?, ?)', ['admin', 'super-admin']);
            })
            ->exists();

        if ($isAdmin || empty($requiredPermissions)) {
            return $next($request);
        }

        $hasPermission = DB::table('permissions as p')
            ->join('permission_roles as pr', 'p.id', '=', 'pr.permission_id')
            ->join('user_role as ur', 'pr.role_id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)
            ->whereIn('p.name', $requiredPermissions)
            ->exists();

        if (!$hasPermission) {
            return response()->json([
                'message' => 'Forbidden: You do not have permission to access this resource.',
            ], 403);
        }

        return $next($request);
    }
}
