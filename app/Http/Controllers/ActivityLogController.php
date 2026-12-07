<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    /**
     * Admin: audit log, newest first. Optional ?user_id=, ?action=, ?search=, ?per_page= (default 50).
     */
    public function index(Request $request): JsonResponse
    {
        $query = ActivityLog::query()->latest('id');

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->query('user_id'));
        }
        if ($request->filled('action') && $request->query('action') !== 'all') {
            $action = trim((string) $request->query('action'));
            $query->where(function ($w) use ($action) {
                $w->where('action', 'like', "%{$action}%")
                    ->orWhere('method', 'like', "%{$action}%");
            });
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($w) use ($search) {
                $w->where('user_name', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('path', 'like', "%{$search}%")
                    ->orWhere('ip', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);

        return response()->json($query->paginate($perPage)->withQueryString());
    }
}
