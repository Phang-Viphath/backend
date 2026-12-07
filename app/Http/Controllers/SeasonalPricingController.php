<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\SeasonalPricing;
use App\Services\DynamicPricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SeasonalPricingController extends Controller
{
    public function __construct(
        private DynamicPricingService $pricingService
    ) {}

    /**
     * Display a listing of seasonal & dynamic pricing rules.
     */
    public function index(Request $request): JsonResponse
    {
        $query = SeasonalPricing::with('room');

        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        if ($request->has('is_active') && $request->query('is_active') !== '') {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = '%' . $request->query('search') . '%';
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                  ->orWhere('description', 'like', $search)
                  ->orWhere('room_type', 'like', $search);
            });
        }

        $rules = $query->orderBy('priority', 'desc')->orderBy('created_at', 'desc')->get();

        // Calculate summary stats across all rules in system (reflecting active status)
        $allRules = SeasonalPricing::all();
        $stats = [
            'total' => $allRules->count(),
            'active' => $allRules->where('is_active', true)->count(),
            'inactive' => $allRules->where('is_active', false)->count(),
            'weekend_rules' => $allRules->where('type', 'weekend')->where('is_active', true)->count(),
            'holiday_rules' => $allRules->where('type', 'holiday')->where('is_active', true)->count(),
            'seasonal_rules' => $allRules->where('type', 'season')->where('is_active', true)->count(),
        ];

        return response()->json([
            'rules' => $rules,
            'stats' => $stats,
        ]);
    }

    /**
     * Store a newly created pricing rule.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['weekend', 'holiday', 'season', 'custom'])],
            'room_type' => ['nullable', 'string', 'max:100'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'start_date' => ['nullable', 'date', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'days_of_week' => ['nullable', 'array'],
            'days_of_week.*' => ['integer', 'between:0,6'],
            'adjustment_type' => ['required', Rule::in(['percentage', 'fixed_amount'])],
            'adjustment_value' => ['required', 'numeric', 'between:-100,500'],
            'priority' => ['nullable', 'integer', 'between:0,1000'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $isActive = true;
        if ($request->has('is_active')) {
            $isActive = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive === null) {
                $isActive = (bool) $request->input('is_active');
            }
        }

        $rule = SeasonalPricing::create([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'room_type' => !empty($validated['room_type']) ? $validated['room_type'] : null,
            'room_id' => $validated['room_id'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'days_of_week' => $validated['days_of_week'] ?? null,
            'adjustment_type' => $validated['adjustment_type'],
            'adjustment_value' => (float) $validated['adjustment_value'],
            'priority' => (int) ($validated['priority'] ?? 0),
            'is_active' => $isActive,
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'message' => 'Dynamic pricing rule created successfully.',
            'rule' => $rule->fresh('room'),
        ], 201);
    }

    /**
     * Display the specified pricing rule.
     */
    public function show($id): JsonResponse
    {
        $rule = SeasonalPricing::with('room')->findOrFail($id);
        return response()->json($rule);
    }

    /**
     * Update the specified pricing rule.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $rule = SeasonalPricing::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['sometimes', 'required', Rule::in(['weekend', 'holiday', 'season', 'custom'])],
            'room_type' => ['nullable', 'string', 'max:100'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'start_date' => ['nullable', 'date', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'days_of_week' => ['nullable', 'array'],
            'days_of_week.*' => ['integer', 'between:0,6'],
            'adjustment_type' => ['sometimes', 'required', Rule::in(['percentage', 'fixed_amount'])],
            'adjustment_value' => ['sometimes', 'required', 'numeric', 'between:-100,500'],
            'priority' => ['nullable', 'integer', 'between:0,1000'],
            'is_active' => ['nullable'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if (array_key_exists('is_active', $validated) || $request->has('is_active')) {
            $parsedActive = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $validated['is_active'] = $parsedActive !== null ? $parsedActive : (bool) $request->input('is_active');
        }

        $rule->update($validated);

        return response()->json([
            'message' => 'Pricing rule updated successfully.',
            'rule' => $rule->fresh('room'),
        ]);
    }

    /**
     * Remove the specified pricing rule.
     */
    public function destroy($id): JsonResponse
    {
        $rule = SeasonalPricing::findOrFail($id);
        $rule->delete();

        return response()->json([
            'message' => 'Pricing rule deleted successfully.',
        ]);
    }

    /**
     * Toggle active status.
     */
    public function toggleActive($id): JsonResponse
    {
        $rule = SeasonalPricing::findOrFail($id);
        $rule->is_active = !(bool) $rule->is_active;
        $rule->save();

        return response()->json([
            'message' => 'Pricing rule status updated.',
            'is_active' => (bool) $rule->is_active,
            'rule' => $rule->fresh('room'),
        ]);
    }

    /**
     * Calculate dynamic pricing for room dates (Public API for website & front desk).
     */
    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'check_in' => ['required', 'date', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date', 'date_format:Y-m-d', 'after:check_in'],
        ]);

        $room = Room::findOrFail($validated['room_id']);
        $calculation = $this->pricingService->calculateRoomStay(
            $room,
            $validated['check_in'],
            $validated['check_out']
        );

        return response()->json($calculation);
    }
}
