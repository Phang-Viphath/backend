<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithList;
use App\Models\RoomMaintenance;
use App\Models\Room;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class RoomMaintenanceController extends Controller
{
    use RespondsWithList;

    /**
     * List maintenance work orders with filtering & statistics.
     */
    public function index(Request $request): JsonResponse
    {
        $query = RoomMaintenance::with(['room:id,number,type,floor,status'])->orderByDesc('id');

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($priority = $request->query('priority')) {
            if ($priority !== 'all') {
                $query->where('priority', $priority);
            }
        }

        if ($roomId = $request->query('room_id')) {
            $query->where('room_id', $roomId);
        }

        if ($category = $request->query('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        if ($search = trim((string)$request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('technician_name', 'like', "%{$search}%")
                    ->orWhereHas('room', function ($rq) use ($search) {
                        $rq->where('number', 'like', "%{$search}%");
                    });
            });
        }

        // Stats calculation
        $all = RoomMaintenance::all();
        $stats = [
            'total' => $all->count(),
            'reported' => $all->where('status', 'reported')->count(),
            'in_progress' => $all->where('status', 'in_progress')->count(),
            'completed' => $all->where('status', 'completed')->count(),
            'urgent' => $all->where('priority', 'urgent')->whereIn('status', ['reported', 'in_progress'])->count(),
            'total_cost' => (float)$all->where('status', 'completed')->sum('cost'),
        ];

        if ($request->filled('per_page')) {
            $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
            $paginator = $query->paginate($perPage)->withQueryString();
            return response()->json([
                'data' => $paginator->items(),
                'maintenances' => $paginator->items(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'stats' => $stats,
            ]);
        }

        $records = $query->get();

        return response()->json([
            'data' => $records,
            'maintenances' => $records,
            'stats' => $stats,
        ]);
    }

    /**
     * Create a new maintenance work order.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => 'required|exists:rooms,id',
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'priority' => 'required|in:low,medium,high,urgent',
            'description' => 'nullable|string|max:2000',
            'technician_name' => 'nullable|string|max:255',
            'cost' => 'nullable|numeric|min:0',
            'expected_completion' => 'nullable|date',
            'set_room_maintenance' => 'nullable|boolean',
        ]);

        $user = auth('api')->user();
        $reportedBy = $user?->name ?? 'Front Desk Staff';

        $maintenance = RoomMaintenance::create([
            'room_id' => $validated['room_id'],
            'title' => $validated['title'],
            'category' => $validated['category'],
            'priority' => $validated['priority'],
            'status' => 'reported',
            'description' => $validated['description'] ?? null,
            'technician_name' => $validated['technician_name'] ?? null,
            'reported_by' => $reportedBy,
            'cost' => isset($validated['cost']) ? (float)$validated['cost'] : 0.00,
            'expected_completion' => $validated['expected_completion'] ?? null,
        ]);

        // Put room to maintenance status if requested (default true)
        $setMaintenance = $request->boolean('set_room_maintenance', true);
        if ($setMaintenance) {
            $room = Room::find($validated['room_id']);
            if ($room && $room->status !== 'occupied') {
                $room->update([
                    'status' => 'maintenance',
                    'cleaning_notes' => "Under maintenance: {$validated['title']} ({$validated['priority']} priority)",
                ]);
            }
        }

        $maintenance->load('room');

        // Audit log
        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'action' => 'create_room_maintenance',
                'description' => "Logged maintenance defect for Room #{$maintenance->room?->number}: {$maintenance->title} (Priority: {$maintenance->priority})",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {}

        return response()->json([
            'message' => 'Maintenance work order created successfully',
            'maintenance' => $maintenance,
        ], 201);
    }

    /**
     * Show single work order details.
     */
    public function show($id): JsonResponse
    {
        $maintenance = RoomMaintenance::with(['room'])->findOrFail($id);
        return response()->json(['maintenance' => $maintenance]);
    }

    /**
     * Update maintenance work order details.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $maintenance = RoomMaintenance::with(['room'])->findOrFail($id);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'category' => 'sometimes|required|string|max:100',
            'priority' => 'sometimes|required|in:low,medium,high,urgent',
            'status' => 'sometimes|required|in:reported,in_progress,completed,cancelled',
            'description' => 'nullable|string|max:2000',
            'technician_name' => 'nullable|string|max:255',
            'cost' => 'nullable|numeric|min:0',
            'expected_completion' => 'nullable|date',
            'resolution_notes' => 'nullable|string|max:2000',
        ]);

        $user = auth('api')->user();

        // If status transitioned to completed via direct update
        if (isset($validated['status']) && $validated['status'] === 'completed' && $maintenance->status !== 'completed') {
            $validated['resolved_at'] = now();
            $validated['resolved_by'] = $user?->name ?? 'Front Desk Staff';
        }

        $maintenance->update($validated);
        $maintenance->refresh()->load('room');

        return response()->json([
            'message' => 'Maintenance work order updated successfully',
            'maintenance' => $maintenance,
        ]);
    }

    /**
     * Resolve and close maintenance work order, setting room back to cleaning or available.
     */
    public function resolve(Request $request, $id): JsonResponse
    {
        $maintenance = RoomMaintenance::with(['room'])->findOrFail($id);

        $validated = $request->validate([
            'resolution_notes' => 'required|string|max:2000',
            'cost' => 'nullable|numeric|min:0',
            'technician_name' => 'nullable|string|max:255',
            'return_room_status' => 'nullable|in:cleaning,available',
        ]);

        $user = auth('api')->user();
        $resolverName = $user?->name ?? 'Front Desk Staff';

        $maintenance->update([
            'status' => 'completed',
            'resolved_at' => now(),
            'resolved_by' => $resolverName,
            'resolution_notes' => $validated['resolution_notes'],
            'cost' => isset($validated['cost']) ? (float)$validated['cost'] : $maintenance->cost,
            'technician_name' => $validated['technician_name'] ?? $maintenance->technician_name,
        ]);

        // Return room to cleaning or available
        $returnStatus = $validated['return_room_status'] ?? 'cleaning';
        $room = $maintenance->room;
        if ($room && $room->status === 'maintenance') {
            $room->update([
                'status' => $returnStatus,
                'cleaning_notes' => "Maintenance completed ({$maintenance->title}). Room set to {$returnStatus}.",
            ]);
        }

        $maintenance->refresh()->load('room');

        // Audit log
        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'action' => 'resolve_room_maintenance',
                'description' => "Resolved maintenance for Room #{$room?->number}: {$maintenance->title}. Cost: \${$maintenance->cost}",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {}

        return response()->json([
            'message' => "Maintenance work order resolved. Room #{$room?->number} set to {$returnStatus}.",
            'maintenance' => $maintenance,
        ]);
    }

    /**
     * Delete a work order.
     */
    public function destroy($id): JsonResponse
    {
        $maintenance = RoomMaintenance::findOrFail($id);
        $maintenance->delete();

        return response()->json(['message' => 'Maintenance work order deleted successfully']);
    }
}
