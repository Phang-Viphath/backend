<?php

namespace App\Http\Controllers;

use App\Models\Historys;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\Rule;

class HistorysController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondsWithList;

    /** Optional ?per_page=, ?search=, ?status=, ?loyalty= for pagination & filtering. */
    public function index(Request $request)
    {
        $query = Historys::with(['guest', 'room', 'reservation'])->latest();

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($w) use ($search) {
                if (is_numeric($search)) {
                    $w->orWhere('id', (int) $search);
                }
                $w->orWhereHas('guest', function ($gq) use ($search) {
                    $gq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            });
        }

        if ($request->filled('loyalty') && $request->query('loyalty') !== 'all') {
            $loyalty = $request->query('loyalty');
            if ($loyalty === 'platinum') {
                $query->where('total_stays', '>=', 20);
            } elseif ($loyalty === 'gold') {
                $query->whereBetween('total_stays', [10, 19]);
            } elseif ($loyalty === 'silver') {
                $query->whereBetween('total_stays', [5, 9]);
            } elseif ($loyalty === 'none') {
                $query->where(function ($w) {
                    $w->whereNull('total_stays')->orWhere('total_stays', '<', 5);
                });
            }
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $status = $request->query('status');
            if ($status === 'vip') {
                $query->where('total_stays', '>=', 20);
            } elseif ($status === 'current') {
                $query->where(function ($w) {
                    $w->whereNull('total_stays')->orWhere('total_stays', '<', 20);
                })->whereHas('reservation', fn ($rq) => $rq->where('status', 'Checked In'));
            } elseif ($status === 'upcoming') {
                $query->where(function ($w) {
                    $w->whereNull('total_stays')->orWhere('total_stays', '<', 20);
                })->whereHas('reservation', fn ($rq) => $rq->whereIn('status', ['Confirmed', 'Pending']));
            } elseif ($status === 'past') {
                $query->where(function ($w) {
                    $w->whereNull('total_stays')->orWhere('total_stays', '<', 20);
                })->where(function ($w) {
                    $w->whereDoesntHave('reservation')
                        ->orWhereHas('reservation', fn ($rq) => $rq->whereNotIn('status', ['Checked In', 'Confirmed', 'Pending']));
                });
            }
        }

        return $this->respondList($request, $query);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'guest_id' => ['required', 'integer', 'exists:guests,id'],
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'reservation_id' => ['required', 'integer', 'exists:reservations,id'],
            'total_stays' => ['sometimes', 'integer', 'min:0'],
            'status' => ['required', Rule::in(['current', 'upcoming', 'past'])],
        ]);

        $history = Historys::create($validated);

        return response()->json(
            $history->load(['guest', 'room', 'reservation']),
            201
        );
    }

    public function show($id)
    {
        try {
            return response()->json(
                Historys::with(['guest', 'room', 'reservation'])->findOrFail($id)
            );
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'History not found'], 404);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $history = Historys::findOrFail($id);

            $validated = $request->validate([
                'guest_id' => ['sometimes', 'integer', 'exists:guests,id'],
                'room_id' => ['sometimes', 'integer', 'exists:rooms,id'],
                'reservation_id' => ['sometimes', 'integer', 'exists:reservations,id'],
                'total_stays' => ['sometimes', 'integer', 'min:0'],
                'status' => ['sometimes', Rule::in(['current', 'upcoming', 'past'])],
            ]);

            $history->update($validated);

            return response()->json(
                $history->load(['guest', 'room', 'reservation'])
            );
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'History not found'], 404);
        }
    }
    
    public function destroy($id)
    {
        try {
            $history = Historys::findOrFail($id);
            $history->delete();

            return response()->json(['message' => 'History deleted successfully']);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'History not found'], 404);
        }
    }
}
