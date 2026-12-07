<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondsWithList;

    /**
     * Admin: List coupons
     */
    public function index(Request $request)
    {
        $query = Coupon::query()->latest();

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($w) use ($search) {
                $w->where('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('type') && $request->query('type') !== 'all') {
            $query->where('type', $request->query('type'));
        }

        return $this->respondList($request, $query);
    }

    /**
     * Admin: Create new coupon
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50|unique:coupons,code',
            'type' => 'required|in:percentage,fixed',
            'value' => 'required|numeric|min:0.01',
            'min_spend' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'usage_limit' => 'nullable|integer|min:1',
            'is_active' => 'boolean',
            'description' => 'nullable|string|max:500',
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $coupon = Coupon::create($validated);

        return response()->json([
            'message' => 'Coupon created successfully',
            'data' => $coupon
        ], 201);
    }

    /**
     * Admin: Update coupon
     */
    public function update(Request $request, $id): JsonResponse
    {
        $coupon = Coupon::findOrFail($id);

        $validated = $request->validate([
            'code' => 'sometimes|string|max:50|unique:coupons,code,' . $coupon->id,
            'type' => 'sometimes|in:percentage,fixed',
            'value' => 'sometimes|numeric|min:0.01',
            'min_spend' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'usage_limit' => 'nullable|integer|min:1',
            'is_active' => 'boolean',
            'description' => 'nullable|string|max:500',
        ]);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper(trim($validated['code']));
        }

        $coupon->update($validated);

        return response()->json([
            'message' => 'Coupon updated successfully',
            'data' => $coupon
        ]);
    }

    /**
     * Admin: Delete coupon
     */
    public function destroy($id): JsonResponse
    {
        $coupon = Coupon::findOrFail($id);
        $coupon->delete();

        return response()->json(['message' => 'Coupon deleted successfully']);
    }

    /**
     * Public: Get currently active public coupons for display in booking/promo banner
     */
    public function activePublic(): JsonResponse
    {
        $today = now()->toDateString();
        $coupons = Coupon::where('is_active', true)
            ->where(function ($q) use ($today) {
                $q->whereNull('start_date')->orWhereDate('start_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
            })
            ->where(function ($q) {
                $q->whereNull('usage_limit')->orWhereRaw('COALESCE(used_count, 0) < usage_limit');
            })
            ->get(['code', 'type', 'value', 'min_spend', 'max_discount', 'description', 'end_date']);

        return response()->json($coupons);
    }

    /**
     * Public: Validate promo code and calculate discount
     */
    public function validatePublic(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string',
            'subtotal' => 'required|numeric|min:0',
        ]);

        $code = strtoupper(trim($request->code));
        $subtotal = (float) $request->subtotal;

        $coupon = Coupon::where('code', $code)->first();

        if (!$coupon) {
            return response()->json([
                'valid' => false,
                'message' => 'Invalid promo code. Please check and try again.'
            ], 404);
        }

        $errorMsg = null;
        if (!$coupon->isValidForAmount($subtotal, $errorMsg)) {
            return response()->json([
                'valid' => false,
                'message' => $errorMsg
            ], 422);
        }

        $discount = $coupon->calculateDiscount($subtotal);
        $finalTotal = max(0, round($subtotal - $discount, 2));

        return response()->json([
            'valid' => true,
            'code' => $coupon->code,
            'type' => $coupon->type,
            'value' => $coupon->value,
            'discount' => $discount,
            'original_subtotal' => $subtotal,
            'final_total' => $finalTotal,
            'description' => $coupon->description,
            'message' => 'Promo code applied successfully!'
        ]);
    }
}
