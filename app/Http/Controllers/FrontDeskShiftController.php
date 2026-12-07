<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\FrontDeskShift;
use App\Models\Reservations;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FrontDeskShiftController extends Controller
{
    public function __construct(
        private TelegramController $telegram
    ) {}

    /**
     * Get the currently active front desk shift (if any).
     */
    public function current(): JsonResponse
    {
        $user = auth('api')->user();

        // Find open shift (prioritize current user, or any active front desk shift)
        $shift = FrontDeskShift::with('user')
            ->where('status', 'open')
            ->orderByRaw("user_id = ? DESC", [$user?->id ?? 0])
            ->latest('opened_at')
            ->first();

        if (!$shift) {
            return response()->json([
                'has_active_shift' => false,
                'shift' => null,
            ]);
        }

        // Compute live metrics from shift opening until now
        $metrics = $this->calculateLiveShiftMetrics($shift);

        return response()->json([
            'has_active_shift' => true,
            'shift' => $shift,
            'live_metrics' => $metrics,
        ]);
    }

    /**
     * Start a new front desk shift.
     */
    public function start(Request $request): JsonResponse
    {
        $user = auth('api')->user();

        // Check if there is already an open shift for this user
        $existing = FrontDeskShift::where('user_id', $user?->id)
            ->where('status', 'open')
            ->first();

        if ($existing) {
            return response()->json([
                'message' => "You already have an active shift (#{$existing->id}: {$existing->shift_name}). Please close or hand it over first.",
                'shift' => $existing,
            ], 422);
        }

        $validated = $request->validate([
            'shift_name' => ['required', 'string', 'max:100'],
            'opening_float_usd' => ['required', 'numeric', 'min:0'],
            'opening_float_khr' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $shift = FrontDeskShift::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'shift_name' => $validated['shift_name'],
            'opened_at' => now(),
            'status' => 'open',
            'opening_float_usd' => (float) $validated['opening_float_usd'],
            'opening_float_khr' => (float) ($validated['opening_float_khr'] ?? 0),
            'expected_cash_usd' => (float) $validated['opening_float_usd'],
            'notes' => $validated['notes'] ?? null,
        ]);

        // Activity log
        try {
            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'shift_start',
                'description' => "{$user->name} started front desk shift '{$shift->shift_name}' with starting cash float \${$shift->opening_float_usd}.",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {}

        // Telegram alert for shift start
        try {
            $tgMsg = "💼 <b>FRONT DESK SHIFT STARTED</b>\n"
                . "━━━━━━━━━━━━━━━━━━━━━\n"
                . "🏷️ <b>Shift:</b> {$shift->shift_name}\n"
                . "👤 <b>Staff On Duty:</b> {$user->name}\n"
                . "💵 <b>Starting Float:</b> \${$shift->opening_float_usd} USD (" . number_format($shift->opening_float_khr) . " KHR)\n"
                . "🕒 <b>Started At:</b> " . $shift->opened_at->format('Y-m-d H:i') . "\n"
                . "━━━━━━━━━━━━━━━━━━━━━\n"
                . "🟢 <i>Cash drawer initialized and active.</i>";
            $this->telegram->sendMessage($tgMsg);
        } catch (\Throwable $te) {}

        return response()->json([
            'message' => "Shift '{$shift->shift_name}' started successfully.",
            'shift' => $shift,
            'live_metrics' => $this->calculateLiveShiftMetrics($shift),
        ], 201);
    }

    /**
     * Get live summary / reconciliation for a shift.
     */
    public function summary($id): JsonResponse
    {
        $shift = FrontDeskShift::with(['user', 'handoverUser'])->findOrFail($id);
        $metrics = $this->calculateLiveShiftMetrics($shift);

        return response()->json([
            'shift' => $shift,
            'live_metrics' => $metrics,
        ]);
    }

    /**
     * Close / Handover front desk shift.
     */
    public function close(Request $request, $id): JsonResponse
    {
        $shift = FrontDeskShift::findOrFail($id);

        if ($shift->status === 'closed') {
            return response()->json([
                'message' => 'This shift is already closed.',
            ], 422);
        }

        $validated = $request->validate([
            'actual_cash_usd' => ['required', 'numeric', 'min:0'],
            'actual_cash_khr' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'handover_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $metrics = $this->calculateLiveShiftMetrics($shift);

        $actualCashUsd = (float) $validated['actual_cash_usd'];
        $actualCashKhr = (float) ($validated['actual_cash_khr'] ?? 0);
        $expectedCashUsd = (float) $metrics['expected_cash_usd'];
        $cashVarianceUsd = round($actualCashUsd - $expectedCashUsd, 2);

        $handoverUserName = null;
        if (!empty($validated['handover_to_user_id'])) {
            $handoverUser = User::find($validated['handover_to_user_id']);
            $handoverUserName = $handoverUser?->name;
        }

        $user = auth('api')->user();
        $closedAt = now();

        $shift->update([
            'closed_at' => $closedAt,
            'status' => 'closed',
            'cash_collected_usd' => $metrics['cash_collected_usd'],
            'cash_refunded_usd' => $metrics['cash_refunded_usd'],
            'khqr_collected_usd' => $metrics['khqr_collected_usd'],
            'card_collected_usd' => $metrics['card_collected_usd'],
            'total_revenue_usd' => $metrics['total_revenue_usd'],
            'expected_cash_usd' => $expectedCashUsd,
            'actual_cash_usd' => $actualCashUsd,
            'actual_cash_khr' => $actualCashKhr,
            'cash_variance_usd' => $cashVarianceUsd,
            'checkins_count' => $metrics['checkins_count'],
            'checkouts_count' => $metrics['checkouts_count'],
            'transfers_count' => $metrics['transfers_count'],
            'notes' => $validated['notes'] ?? $shift->notes,
            'handover_to_user_id' => $validated['handover_to_user_id'] ?? null,
            'handover_to_user_name' => $handoverUserName,
        ]);

        // Activity log
        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'action' => 'shift_close',
                'description' => "{$user?->name} closed shift '{$shift->shift_name}'. Expected: \${$expectedCashUsd}, Actual: \${$actualCashUsd}, Variance: \${$cashVarianceUsd}.",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {}

        // Telegram alert for shift close & handover
        try {
            $varianceText = $cashVarianceUsd == 0
                ? "✅ <b>Balanced ($0.00)</b>"
                : ($cashVarianceUsd > 0 ? "🔵 <b>Cash Over (+\${$cashVarianceUsd})</b>" : "🔴 <b>Cash Short (-\$" . abs($cashVarianceUsd) . ")</b>");

            $durationMinutes = $shift->opened_at->diffInMinutes($closedAt);
            $hours = floor($durationMinutes / 60);
            $mins = $durationMinutes % 60;
            $durationStr = "{$hours}h {$mins}m";

            $tgMsg = "🏁 <b>FRONT DESK SHIFT CLOSED & HANDOVER</b>\n"
                . "━━━━━━━━━━━━━━━━━━━━━\n"
                . "🏷️ <b>Shift:</b> {$shift->shift_name}\n"
                . "👤 <b>Staff:</b> {$shift->user_name}\n"
                . ($handoverUserName ? "🤝 <b>Handover To:</b> {$handoverUserName}\n" : "")
                . "⏱️ <b>Duration:</b> {$durationStr} ({$shift->opened_at->format('H:i')} - {$closedAt->format('H:i')})\n"
                . "━━━━━━━━━━━━━━━━━━━━━\n"
                . "💵 <b>Starting Float:</b> \${$shift->opening_float_usd}\n"
                . "📥 <b>Cash Collected:</b> +\${$metrics['cash_collected_usd']}\n"
                . "📤 <b>Cash Refunded:</b> -\${$metrics['cash_refunded_usd']}\n"
                . "📱 <b>Bakong KHQR:</b> \${$metrics['khqr_collected_usd']}\n"
                . "💰 <b>Total Revenue:</b> \${$metrics['total_revenue_usd']}\n"
                . "━━━━━━━━━━━━━━━━━━━━━\n"
                . "🎯 <b>Expected Cash:</b> \${$expectedCashUsd}\n"
                . "💵 <b>Actual Counted:</b> \${$actualCashUsd} (" . number_format($actualCashKhr) . " KHR)\n"
                . "⚖️ <b>Variance:</b> {$varianceText}\n"
                . "━━━━━━━━━━━━━━━━━━━━━\n"
                . "📊 <b>Ops:</b> {$metrics['checkins_count']} Check-ins | {$metrics['checkouts_count']} Check-outs | {$metrics['transfers_count']} Transfers\n"
                . (!empty($shift->notes) ? "📝 <b>Notes:</b> {$shift->notes}\n" : "");

            $this->telegram->sendMessage($tgMsg);
        } catch (\Throwable $te) {}

        return response()->json([
            'message' => "Shift closed successfully. Reconciliation completed.",
            'shift' => $shift->fresh(['user', 'handoverUser']),
            'summary' => $metrics,
        ]);
    }

    /**
     * List all past shifts.
     */
    public function index(Request $request): JsonResponse
    {
        $query = FrontDeskShift::with(['user', 'handoverUser'])->latest('opened_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($userId = $request->query('user_id')) {
            $query->where('user_id', $userId);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('shift_name', 'like', "%{$search}%")
                  ->orWhere('user_name', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $perPage = (int) $request->query('per_page', 15);
        $shifts = $query->paginate($perPage);

        return response()->json($shifts);
    }

    /**
     * Calculate live operational and financial figures during the shift window.
     */
    private function calculateLiveShiftMetrics(FrontDeskShift $shift): array
    {
        $startTime = $shift->opened_at;
        $endTime = $shift->closed_at ?? now();

        // 1. Check-ins during shift
        $checkinsCount = Reservations::whereBetween('updated_at', [$startTime, $endTime])
            ->whereIn('status', ['Checked In', 'checked in', 'Checked-in', 'checked-in'])
            ->count();

        // 2. Check-outs settled during shift
        $settlements = Reservations::whereBetween('settled_at', [$startTime, $endTime])
            ->orWhere(function ($q) use ($startTime, $endTime) {
                $q->whereBetween('updated_at', [$startTime, $endTime])
                  ->whereIn('status', ['Checked Out', 'checked out', 'Checked-out', 'checked-out']);
            })
            ->get();

        $checkoutsCount = $settlements->count();

        // 3. Financial calculations:
        // Walk-in / direct cash reservations created during shift
        $cashCollected = 0.0;
        $khqrCollected = 0.0;
        $cardCollected = 0.0;
        $cashRefunded = 0.0;

        foreach ($settlements as $res) {
            $depositRefund = (float) ($res->deposit_refunded ?? 0);
            $cashRefunded += $depositRefund;

            $notes = (string) ($res->settlement_notes ?? '');
            $minibar = (float) ($res->minibar_charges ?? 0);

            // Check payment method in settlement notes or default to cash
            if (str_contains(strtolower($notes), 'khqr') || str_contains(strtolower($notes), 'bakong')) {
                $khqrCollected += $minibar;
            } elseif (str_contains(strtolower($notes), 'card')) {
                $cardCollected += $minibar;
            } else {
                $cashCollected += $minibar;
            }
        }

        // Add reservations created and confirmed during shift
        $newReservations = Reservations::whereBetween('created_at', [$startTime, $endTime])
            ->whereNotIn('status', ['Cancelled', 'cancelled'])
            ->get();

        foreach ($newReservations as $nr) {
            $total = (float) ($nr->total ?? 0);
            if (!empty($nr->payment_md5)) {
                $khqrCollected += $total;
            } else {
                // Front desk direct cash
                $cashCollected += $total;
            }
        }

        // Room transfers during shift
        $transfersCount = 0;
        $transferredReservations = Reservations::whereNotNull('room_transfers')->get();
        foreach ($transferredReservations as $tr) {
            $list = $tr->room_transfers;
            if (is_array($list)) {
                foreach ($list as $record) {
                    $at = isset($record['transferred_at']) ? Carbon::parse($record['transferred_at']) : null;
                    if ($at && $at->between($startTime, $endTime)) {
                        $transfersCount++;
                    }
                }
            }
        }

        $totalRevenue = round($cashCollected + $khqrCollected + $cardCollected, 2);
        $expectedCash = round($shift->opening_float_usd + $cashCollected - $cashRefunded, 2);

        return [
            'shift_id' => $shift->id,
            'shift_name' => $shift->shift_name,
            'opened_at' => $shift->opened_at->toDateTimeString(),
            'closed_at' => $shift->closed_at?->toDateTimeString(),
            'is_open' => $shift->isOpen(),
            'duration_formatted' => $shift->opened_at->diffForHumans(now(), true),
            'opening_float_usd' => (float) $shift->opening_float_usd,
            'opening_float_khr' => (float) $shift->opening_float_khr,
            'cash_collected_usd' => round($cashCollected, 2),
            'cash_refunded_usd' => round($cashRefunded, 2),
            'khqr_collected_usd' => round($khqrCollected, 2),
            'card_collected_usd' => round($cardCollected, 2),
            'total_revenue_usd' => $totalRevenue,
            'expected_cash_usd' => $expectedCash,
            'checkins_count' => $checkinsCount,
            'checkouts_count' => $checkoutsCount,
            'transfers_count' => $transfersCount,
        ];
    }
}
