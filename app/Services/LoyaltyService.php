<?php

namespace App\Services;

use App\Models\Guests;
use App\Models\Reservations;

class LoyaltyService
{
    public const TIER_BRONZE = 'Bronze';
    public const TIER_SILVER = 'Silver';
    public const TIER_GOLD = 'Gold';
    public const TIER_PLATINUM = 'Platinum';

    /**
     * Tier thresholds:
     * - Silver: Spent >= $100 or Stays >= 2 (5% discount)
     * - Gold: Spent >= $300 or Stays >= 5 (10% discount)
     * - Platinum: Spent >= $600 or Stays >= 10 (15% discount)
     */
    public const TIERS = [
        self::TIER_BRONZE => [
            'name' => 'Bronze',
            'label_en' => 'Bronze Member',
            'label_kh' => 'សមាជិកស្ពាន់ (ទូទៅ)',
            'icon' => 'workspace_premium',
            'badge_color' => '#b45309',
            'min_spent' => 0,
            'min_stays' => 0,
            'discount_percent' => 0,
            'points_multiplier' => 1.0,
            'perks_en' => [
                'Earn 1 point per $1 spent',
                'Complimentary high-speed Wi-Fi',
                'Standard hotel amenities',
            ],
            'perks_kh' => [
                'ទទួលបាន ១ ពិន្ទុរៀងរាល់ការចំណាយ $១',
                'សេវាអ៊ីនធឺណិត Wi-Fi ល្បឿនលឿនឥតគិតថ្លៃ',
                'សម្ភារប្រើប្រាស់បន្ទប់ស្តង់ដារ',
            ],
        ],
        self::TIER_SILVER => [
            'name' => 'Silver',
            'label_en' => 'Silver VIP',
            'label_kh' => 'សមាជិកប្រាក់ VIP',
            'icon' => 'military_tech',
            'badge_color' => '#64748b',
            'min_spent' => 100,
            'min_stays' => 2,
            'discount_percent' => 5,
            'points_multiplier' => 1.25,
            'perks_en' => [
                '5% Instant discount on all room bookings',
                'Early check-in from 12:00 PM (subject to room availability)',
                'Priority in-room customer support',
                'Earn 1.25x loyalty points',
            ],
            'perks_kh' => [
                'បញ្ចុះតម្លៃ ៥% ភ្លាមៗរាល់ការកក់បន្ទប់',
                'អាច Check-in មុនម៉ោងចាប់ពីម៉ោង ១២:០០ ថ្ងៃត្រង់ (តាមបន្ទប់ទំនេរ)',
                'ការឆ្លើយតប និងបម្រើសេវាកម្មក្នុងបន្ទប់រហ័ស',
                'ទទួលបានពិន្ទុគុណនឹង ១.២៥ ដង',
            ],
        ],
        self::TIER_GOLD => [
            'name' => 'Gold',
            'label_en' => 'Gold VIP',
            'label_kh' => 'សមាជិកមាស VIP',
            'icon' => 'hotel_class',
            'badge_color' => '#d97706',
            'min_spent' => 300,
            'min_stays' => 5,
            'discount_percent' => 10,
            'points_multiplier' => 1.5,
            'perks_en' => [
                '10% Instant discount on all room bookings',
                'Complimentary Welcome Drink & Fresh Fruit Basket',
                'Guaranteed late check-out until 1:30 PM',
                'Earn 1.5x loyalty points',
            ],
            'perks_kh' => [
                'បញ្ចុះតម្លៃ ១០% ភ្លាមៗរាល់ការកក់បន្ទប់',
                'ភេសជ្ជៈស្វាគមន៍ & កន្ត្រកផ្លែឈើស្រស់ក្នុងបន្ទប់ឥតគិតថ្លៃ',
                'ពន្យារពេល Check-out រហូតដល់ម៉ោង ១:៣០ រសៀល',
                'ទទួលបានពិន្ទុគុណនឹង ១.៥ ដង',
            ],
        ],
        self::TIER_PLATINUM => [
            'name' => 'Platinum',
            'label_en' => 'Platinum Elite VIP',
            'label_kh' => 'សមាជិកផ្លាទីន Elite VIP',
            'icon' => 'diamond',
            'badge_color' => '#7e22ce',
            'min_spent' => 600,
            'min_stays' => 10,
            'discount_percent' => 15,
            'points_multiplier' => 2.0,
            'perks_en' => [
                '15% Instant discount on all room bookings',
                'Complimentary Minibar Drinks on arrival',
                'Late check-out until 2:00 PM & Early check-in from 11:00 AM',
                'Dedicated VIP Concierge & Free Room Upgrade (when available)',
                'Earn 2x loyalty points',
            ],
            'perks_kh' => [
                'បញ្ចុះតម្លៃ ១៥% ភ្លាមៗរាល់ការកក់បន្ទប់',
                'ភេសជ្ជៈក្នុង Minibar ឥតគិតថ្លៃនៅពេលមកដល់លើកដំបូង',
                'Check-out យឺតរហូតដល់ម៉ោង ២:០០ រសៀល & Check-in ព្រឹកម៉ោង ១១:០០',
                'សេវា VIP Concierge ផ្ទាល់ខ្លួន & ឡើងកម្រិតបន្ទប់ឥតគិតថ្លៃ (បើទំនេរ)',
                'ទទួលបានពិន្ទុគុណនឹង ២.០ ដង',
            ],
        ],
    ];

    /**
     * Compute full loyalty breakdown for a guest and synchronize DB columns.
     */
    public function getGuestLoyaltySummary(Guests $guest): array
    {
        $nonCancelledReservations = Reservations::where('guest_id', $guest->id)
            ->where('status', '!=', 'Cancelled')
            ->get();

        $totalSpent = (float) $nonCancelledReservations->sum('total');
        $totalStays = $nonCancelledReservations->where('status', 'Checked Out')->count();
        $totalBookings = $nonCancelledReservations->count();

        // Determine tier
        $tierKey = self::TIER_BRONZE;
        if ($totalSpent >= 600 || $totalBookings >= 10) {
            $tierKey = self::TIER_PLATINUM;
        } elseif ($totalSpent >= 300 || $totalBookings >= 5) {
            $tierKey = self::TIER_GOLD;
        } elseif ($totalSpent >= 100 || $totalBookings >= 2) {
            $tierKey = self::TIER_SILVER;
        }

        $tierConfig = self::TIERS[$tierKey];
        $multiplier = $tierConfig['points_multiplier'];
        $earnedPoints = (int) round($totalSpent * $multiplier);
        $redeemedPoints = (int) $nonCancelledReservations->sum('points_redeemed');
        $availablePoints = max(0, $earnedPoints - $redeemedPoints);

        // Calculate progress to next tier
        $nextTier = null;
        $progress = 100;
        $amountNeeded = 0.0;
        $staysNeeded = 0;

        if ($tierKey === self::TIER_BRONZE) {
            $nextTier = self::TIER_SILVER;
            $targetSpent = self::TIERS[self::TIER_SILVER]['min_spent'];
            $targetStays = self::TIERS[self::TIER_SILVER]['min_stays'];
            $spentProg = min(100, ($totalSpent / $targetSpent) * 100);
            $staysProg = min(100, ($totalBookings / $targetStays) * 100);
            $progress = round(max($spentProg, $staysProg), 1);
            $amountNeeded = max(0, round($targetSpent - $totalSpent, 2));
            $staysNeeded = max(0, $targetStays - $totalBookings);
        } elseif ($tierKey === self::TIER_SILVER) {
            $nextTier = self::TIER_GOLD;
            $targetSpent = self::TIERS[self::TIER_GOLD]['min_spent'];
            $targetStays = self::TIERS[self::TIER_GOLD]['min_stays'];
            $spentProg = min(100, (($totalSpent - 100) / ($targetSpent - 100)) * 100);
            $staysProg = min(100, (($totalBookings - 2) / ($targetStays - 2)) * 100);
            $progress = round(max(0, max($spentProg, $staysProg)), 1);
            $amountNeeded = max(0, round($targetSpent - $totalSpent, 2));
            $staysNeeded = max(0, $targetStays - $totalBookings);
        } elseif ($tierKey === self::TIER_GOLD) {
            $nextTier = self::TIER_PLATINUM;
            $targetSpent = self::TIERS[self::TIER_PLATINUM]['min_spent'];
            $targetStays = self::TIERS[self::TIER_PLATINUM]['min_stays'];
            $spentProg = min(100, (($totalSpent - 300) / ($targetSpent - 300)) * 100);
            $staysProg = min(100, (($totalBookings - 5) / ($targetStays - 5)) * 100);
            $progress = round(max(0, max($spentProg, $staysProg)), 1);
            $amountNeeded = max(0, round($targetSpent - $totalSpent, 2));
            $staysNeeded = max(0, $targetStays - $totalBookings);
        }

        // Keep database record synchronized
        if (
            $guest->loyalty_tier !== $tierKey ||
            (int) $guest->loyalty_points !== $availablePoints ||
            abs((float) $guest->lifetime_spent - $totalSpent) > 0.01
        ) {
            $guest->updateQuietly([
                'loyalty_tier' => $tierKey,
                'loyalty_points' => $availablePoints,
                'lifetime_spent' => $totalSpent,
            ]);
        }

        return [
            'guest_id' => $guest->id,
            'guest_name' => $guest->name,
            'guest_email' => $guest->email,
            'tier' => $tierKey,
            'tier_label' => $tierConfig['label_en'],
            'tier_label_kh' => $tierConfig['label_kh'],
            'icon' => $tierConfig['icon'],
            'badge_color' => $tierConfig['badge_color'],
            'discount_percent' => $tierConfig['discount_percent'],
            'points' => $availablePoints,
            'earned_points' => $earnedPoints,
            'redeemed_points' => $redeemedPoints,
            'points_per_dollar' => 100,
            'min_redeem_points' => 10,
            'lifetime_spent' => $totalSpent,
            'total_bookings' => $totalBookings,
            'total_stays' => $totalStays,
            'next_tier' => $nextTier,
            'next_tier_progress' => min(100, $progress),
            'amount_to_next_tier' => $amountNeeded,
            'stays_to_next_tier' => $staysNeeded,
            'perks_en' => $tierConfig['perks_en'],
            'perks_kh' => $tierConfig['perks_kh'],
            'is_vip' => in_array($tierKey, [self::TIER_SILVER, self::TIER_GOLD, self::TIER_PLATINUM]),
        ];
    }

    /**
     * Calculate loyalty discount for a given subtotal.
     */
    public function calculateLoyaltyDiscount(Guests $guest, float $roomSubtotal): array
    {
        $summary = $this->getGuestLoyaltySummary($guest);
        $percent = (int) ($summary['discount_percent'] ?? 0);

        if ($percent <= 0 || $roomSubtotal <= 0) {
            return [
                'discount_amount' => 0.0,
                'tier' => $summary['tier'],
                'percent' => 0,
                'summary' => $summary,
            ];
        }

        $discount = round($roomSubtotal * ($percent / 100), 2);

        return [
            'discount_amount' => $discount,
            'tier' => $summary['tier'],
            'percent' => $percent,
            'summary' => $summary,
        ];
    }

    /**
     * Calculate dollar discount for redeeming loyalty points (100 pts = $1.00).
     */
    public function calculatePointsRedemption(Guests $guest, int $requestedPoints, float $remainingPayable): array
    {
        if ($requestedPoints <= 0 || $remainingPayable <= 0) {
            return ['points_redeemed' => 0, 'discount_amount' => 0.0];
        }

        $summary = $this->getGuestLoyaltySummary($guest);
        $available = (int) ($summary['points'] ?? 0);

        if ($requestedPoints > $available) {
            throw new \InvalidArgumentException("Insufficient loyalty points. Available: {$available} pts.");
        }

        $maxRedeemableByTotal = (int) floor($remainingPayable * 100);
        $pointsToRedeem = min($requestedPoints, $available, $maxRedeemableByTotal);

        if ($pointsToRedeem < 10) {
            return ['points_redeemed' => 0, 'discount_amount' => 0.0];
        }

        $discount = round($pointsToRedeem / 100, 2);

        return [
            'points_redeemed' => $pointsToRedeem,
            'discount_amount' => $discount,
        ];
    }
}
