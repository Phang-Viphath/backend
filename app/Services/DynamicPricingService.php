<?php

namespace App\Services;

use App\Models\Room;
use App\Models\SeasonalPricing;
use Carbon\Carbon;

class DynamicPricingService
{
    /**
     * Calculate dynamic pricing for a room stay between check_in and check_out.
     *
     * @param Room $room
     * @param string|Carbon $checkIn
     * @param string|Carbon $checkOut
     * @return array
     */
    public function calculateRoomStay(Room $room, string|Carbon $checkIn, string|Carbon $checkOut): array
    {
        $startDate = Carbon::parse($checkIn)->startOfDay();
        $endDate = Carbon::parse($checkOut)->startOfDay();

        if ($endDate->lte($startDate)) {
            $endDate = (clone $startDate)->addDay();
        }

        $nights = max(1, $startDate->diffInDays($endDate));
        $basePrice = (float) $room->price;

        // Fetch active rules ordered by priority desc (higher priority rules evaluate first)
        $activeRules = SeasonalPricing::where('is_active', true)
            ->whereNotNull('is_active')
            ->orderBy('priority', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $nightlyBreakdown = [];
        $totalAdjustedSubtotal = 0.0;
        $totalOriginalSubtotal = 0.0;
        $appliedRulesMap = [];

        $currentDate = clone $startDate;
        while ($currentDate->lt($endDate)) {
            $dateStr = $currentDate->format('Y-m-d');
            $dayName = $currentDate->format('l');
            $dayOfWeek = (int) $currentDate->dayOfWeek; // 0=Sun, 6=Sat

            $appliedRule = null;
            $nightRate = $basePrice;
            $difference = 0.0;

            // Find matching rule with highest priority (strictly check is_active)
            foreach ($activeRules as $rule) {
                if ($rule->is_active && $rule->appliesTo($currentDate, $room)) {
                    $calc = $rule->calculateAdjustment($basePrice);
                    $appliedRule = $calc;
                    $nightRate = $calc['final_price'];
                    $difference = $calc['difference'];

                    $appliedRulesMap[$rule->name] = [
                        'name' => $rule->name,
                        'type' => $rule->type,
                        'adjustment_type' => $rule->adjustment_type,
                        'adjustment_value' => (float) $rule->adjustment_value,
                    ];
                    break; // Apply highest priority rule
                }
            }

            $nightlyBreakdown[] = [
                'date' => $dateStr,
                'day_name' => $dayName,
                'day_of_week' => $dayOfWeek,
                'is_weekend' => in_array($dayOfWeek, [5, 6], true), // Fri or Sat
                'base_price' => $basePrice,
                'applied_rule' => $appliedRule,
                'difference' => $difference,
                'final_price' => $nightRate,
            ];

            $totalOriginalSubtotal += $basePrice;
            $totalAdjustedSubtotal += $nightRate;

            $currentDate->addDay();
        }

        $totalAdjustment = round($totalAdjustedSubtotal - $totalOriginalSubtotal, 2);
        $avgNightlyRate = $nights > 0 ? round($totalAdjustedSubtotal / $nights, 2) : $basePrice;

        return [
            'room_id' => $room->id,
            'room_number' => $room->number,
            'room_type' => $room->type,
            'check_in' => $startDate->format('Y-m-d'),
            'check_out' => $endDate->format('Y-m-d'),
            'total_nights' => $nights,
            'base_price_per_night' => $basePrice,
            'average_nightly_rate' => $avgNightlyRate,
            'original_subtotal' => round($totalOriginalSubtotal, 2),
            'adjusted_subtotal' => round($totalAdjustedSubtotal, 2),
            'total_adjustment' => $totalAdjustment,
            'has_seasonal_pricing' => abs($totalAdjustment) > 0.001,
            'applied_rules' => array_values($appliedRulesMap),
            'nightly_breakdown' => $nightlyBreakdown,
        ];
    }
}
