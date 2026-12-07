<?php

namespace App\Http\Controllers;

use App\Models\Reservations;
use App\Models\Room;
use App\Models\DailyNightAudit;
use App\Models\HotelExpense;
use App\Models\PosOrder;
use App\Models\RoomMaintenance;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportsController extends Controller
{
    private TelegramController $telegramController;

    public function __construct()
    {
        $this->telegramController = new TelegramController();
    }
    public function index(Request $request): JsonResponse
    {
        $period = $request->query('period', 'month');

        $today = Carbon::today();
        $start = null;
        $end = null;

        if ($period === 'custom') {
            $start = $request->query('start') ? Carbon::parse($request->query('start'))->startOfDay() : null;
            $end = $request->query('end') ? Carbon::parse($request->query('end'))->endOfDay() : null;
        }

        if (!$start || !$end) {
            switch ($period) {
                case 'day':
                    $start = $today->copy()->startOfDay();
                    $end = $today->copy()->endOfDay();
                    break;
                case 'week':
                    $start = $today->copy()->subDays(6)->startOfDay();
                    $end = $today->copy()->endOfDay();
                    break;
                case 'quarter':
                    $start = $today->copy()->subMonths(3)->addDay()->startOfDay();
                    $end = $today->copy()->endOfDay();
                    break;
                case 'year':
                    $start = $today->copy()->subYear()->addDay()->startOfDay();
                    $end = $today->copy()->endOfDay();
                    break;
                case 'all':
                    $earliest = Reservations::where('status', '!=', 'Cancelled')->min('check_in');
                    $start = $earliest ? Carbon::parse($earliest)->startOfDay() : $today->copy()->subYear()->startOfDay();
                    $end = $today->copy()->endOfDay();
                    break;
                case 'month':
                default:
                    $start = $today->copy()->subMonth()->addDay()->startOfDay();
                    $end = $today->copy()->endOfDay();
                    break;
            }
        }

        $startDate = $start->toDateString();
        $endExclusiveDate = $end->copy()->addDay()->toDateString();

        $roomsCount = (int) Room::count();
        $days = max(1, $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);

        $reservationsInRangeQuery = Reservations::query()
            ->where('status', '!=', 'Cancelled')
            ->where('check_in', '<', $endExclusiveDate)
            ->where('check_out', '>', $startDate);

        $bookings = (int) (clone $reservationsInRangeQuery)->count();
        $revenue = (float) (clone $reservationsInRangeQuery)->sum('total');

        $roomNights = (float) (clone $reservationsInRangeQuery)
            ->selectRaw(
                'COALESCE(SUM(GREATEST(0, DATEDIFF(LEAST(check_out, ?), GREATEST(check_in, ?)))), 0) as room_nights',
                [$endExclusiveDate, $startDate]
            )
            ->value('room_nights');

        $availableRoomNights = $roomsCount > 0 ? ($roomsCount * $days) : 0;

        $occupancyRate = $availableRoomNights > 0 ? round(($roomNights / $availableRoomNights) * 100, 1) : 0.0;
        $adr = $roomNights > 0 ? round($revenue / $roomNights, 2) : 0.0;
        $revpar = $availableRoomNights > 0 ? round($revenue / $availableRoomNights, 2) : 0.0;

        $monthly = Reservations::query()
            ->where('status', '!=', 'Cancelled')
            ->whereBetween('check_in', [$startDate, $end->toDateString()])
            ->selectRaw("DATE_FORMAT(check_in, '%Y-%m') as ym")
            ->selectRaw('COUNT(*) as bookings')
            ->selectRaw('COALESCE(SUM(total), 0) as revenue')
            ->selectRaw('COALESCE(SUM(DATEDIFF(check_out, check_in)), 0) as room_nights')
            ->groupBy('ym')
            ->orderBy('ym', 'desc')
            ->get()
            ->map(function ($row) use ($roomsCount) {
                $ym = (string) $row->ym;
                $monthStart = Carbon::createFromFormat('Y-m', $ym)->startOfMonth();
                $daysInMonth = $monthStart->daysInMonth;

                $availableRoomNights = $roomsCount > 0 ? ($roomsCount * $daysInMonth) : 0;
                $roomNights = (float) $row->room_nights;
                $revenue = (float) $row->revenue;

                return [
                    'month' => $monthStart->format('F Y'),
                    'occupancy' => $availableRoomNights > 0 ? round(($roomNights / $availableRoomNights) * 100, 1) : 0.0,
                    'adr' => $roomNights > 0 ? round($revenue / $roomNights, 2) : 0.0,
                    'revpar' => $availableRoomNights > 0 ? round($revenue / $availableRoomNights, 2) : 0.0,
                    'revenue' => round($revenue, 2),
                    'bookings' => (int) $row->bookings,
                ];
            });

        $dailyAgg = Reservations::query()
            ->where('status', '!=', 'Cancelled')
            ->whereBetween('check_in', [$startDate, $end->toDateString()])
            ->selectRaw('DATE(check_in) as d')
            ->selectRaw('COUNT(*) as bookings')
            ->selectRaw('COALESCE(SUM(total), 0) as revenue')
            ->groupBy('d')
            ->orderBy('d', 'asc')
            ->get();

        $dailyMap = $dailyAgg->keyBy(function ($row) {
            return (string) $row->d;
        });

        $series = [];
        foreach (CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()) as $date) {
            $d = $date->toDateString();
            $row = $dailyMap->get($d);
            $series[] = [
                'date' => $d,
                'label' => $date->format('M d'),
                'bookings' => (int) ($row->bookings ?? 0),
                'revenue' => round((float) ($row->revenue ?? 0), 2),
            ];
        }

        $revenueByTypeRows = DB::table('reservations as res')
            ->join('rooms as rm', 'rm.id', '=', 'res.room_id')
            ->where('res.status', '!=', 'Cancelled')
            ->whereBetween('res.check_in', [$startDate, $end->toDateString()])
            ->groupBy('rm.type')
            ->selectRaw('rm.type as room_type')
            ->selectRaw('COALESCE(SUM(res.total), 0) as revenue')
            ->orderByDesc('revenue')
            ->get();

        $topTypes = $revenueByTypeRows->take(2)->values();
        $otherRevenue = (float) $revenueByTypeRows->slice(2)->sum('revenue');

        $revenueBySource = $topTypes->map(function ($row) {
            return [
                'key' => (string) $row->room_type,
                'label' => (string) $row->room_type,
                'revenue' => round((float) $row->revenue, 2),
            ];
        })->values()->all();

        if ($otherRevenue > 0) {
            $revenueBySource[] = [
                'key' => 'Other',
                'label' => 'Other',
                'revenue' => round($otherRevenue, 2),
            ];
        }

        $fbRevenue = 0.0;
        if (Schema::hasTable('pos_orders')) {
            $fbRevenue = (float) PosOrder::whereIn('status', ['preparing', 'delivered'])
                ->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $end->toDateString())
                ->sum('total');
        }

        $maintenanceCost = 0.0;
        if (Schema::hasTable('room_maintenances')) {
            $maintenanceCost = (float) RoomMaintenance::where('status', 'completed')
                ->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $end->toDateString())
                ->sum('cost');
        }

        $operatingExpenses = 0.0;
        if (Schema::hasTable('hotel_expenses')) {
            $operatingExpenses = (float) HotelExpense::whereDate('expense_date', '>=', $startDate)
                ->whereDate('expense_date', '<=', $end->toDateString())
                ->sum('amount');
        }

        $grossRevenue = round($revenue + $fbRevenue, 2);
        $totalExpenses = round($maintenanceCost + $operatingExpenses, 2);
        $netProfit = round($grossRevenue - $totalExpenses, 2);

        return response()->json([
            'period' => $period,
            'range' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'days' => $days,
            ],
            'kpis' => [
                'occupancy_rate' => $occupancyRate,
                'adr' => $adr,
                'revpar' => $revpar,
                'total_revenue' => round($revenue, 2),
                'fb_revenue' => round($fbRevenue, 2),
                'gross_revenue' => $grossRevenue,
                'maintenance_cost' => round($maintenanceCost, 2),
                'operating_expenses' => round($operatingExpenses, 2),
                'total_expenses' => $totalExpenses,
                'net_profit' => $netProfit,
                'bookings' => $bookings,
                'room_nights' => $roomNights,
                'rooms' => $roomsCount,
            ],
            'analytics' => [
                'reservations_daily' => $series,
                'revenue_by_source' => $revenueBySource,
            ],
            'monthly_summary' => $monthly,
        ]);
    }

    public function nightAudit(Request $request): JsonResponse
    {
        $dateStr = $request->query('date', Carbon::today()->toDateString());
        $date = Carbon::parse($dateStr);

        // Check if an official closed audit record exists
        $savedAudit = DailyNightAudit::whereDate('audit_date', $dateStr)->first();

        // Active transactions tied to this date (check-in, created, settled, or checked out today):
        $transactions = Reservations::with(['guest', 'room'])
            ->where(function ($q) use ($dateStr) {
                $q->whereDate('check_in', $dateStr)
                  ->orWhereDate('created_at', $dateStr)
                  ->orWhereDate('settled_at', $dateStr)
                  ->orWhereDate('actual_checkout_at', $dateStr);
            })
            ->where('status', '!=', 'Cancelled')
            ->orderByDesc('id')
            ->get();

        // Financial calculations
        $totalRevenue = 0.0;
        $roomRevenue = 0.0;
        $totalAddons = 0.0;
        $totalMinibar = 0.0;
        $totalLateCheckout = 0.0;
        $totalDiscount = 0.0;
        $cashTotal = 0.0;
        $onlineTotal = 0.0;

        foreach ($transactions as $res) {
            $baseTotal = (float) $res->total;
            $minibar = (float) ($res->minibar_charges ?? 0);
            $lateFee = (float) ($res->late_checkout_fee ?? 0);
            $discount = (float) ($res->discount_amount ?? 0);

            $addonsForRes = 0.0;
            if (is_array($res->add_ons)) {
                foreach ($res->add_ons as $addon) {
                    $price = (float) ($addon['price'] ?? 0);
                    $qty = max(1, (int) ($addon['qty'] ?? 1));
                    $addonsForRes += $price * $qty;
                }
            }

            $roomOnly = max(0, $baseTotal - $addonsForRes);
            $effectiveTotal = $baseTotal + $minibar + $lateFee;

            $roomRevenue += $roomOnly;
            $totalAddons += $addonsForRes;
            $totalMinibar += $minibar;
            $totalLateCheckout += $lateFee;
            $totalDiscount += $discount;
            $totalRevenue += $effectiveTotal;

            if (!empty($res->payment_md5) || strcasecmp((string) ($res->settlement_payment_method ?? ''), 'Bakong KHQR') === 0) {
                $onlineTotal += $effectiveTotal;
            } else {
                $cashTotal += $effectiveTotal;
            }
        }

        // Daily POS / In-Room Dining Orders (non-cancelled)
        $posOrders = PosOrder::whereDate('created_at', $dateStr)
            ->where('status', '!=', 'cancelled')
            ->get();
        $posRevenue = (float) $posOrders->sum('total');
        foreach ($posOrders as $ord) {
            $ordTotal = (float) $ord->total;
            if ($ord->payment_status === 'paid_khqr') {
                $onlineTotal += $ordTotal;
            } elseif ($ord->payment_status === 'paid_cash') {
                $cashTotal += $ordTotal;
            }
        }
        $totalRevenue += $posRevenue;

        // Daily Hotel Expenses
        $dailyExpenses = HotelExpense::whereDate('expense_date', $dateStr)->get();
        $expensesTotal = (float) $dailyExpenses->sum('amount');
        $netProfit = round($totalRevenue - $expensesTotal, 2);

        // Daily front desk operations
        $checkinsCount = Reservations::whereDate('check_in', $dateStr)
            ->whereIn('status', ['Confirmed', 'Checked In', 'Checked Out'])
            ->count();

        $checkoutsCount = Reservations::whereDate('check_out', $dateStr)
            ->where('status', 'Checked Out')
            ->count();

        $occupiedRoomsCount = Reservations::where('check_in', '<=', $dateStr)
            ->where('check_out', '>', $dateStr)
            ->whereIn('status', ['Checked In', 'Confirmed'])
            ->count();

        $cancellationsCount = Reservations::where('status', 'Cancelled')
            ->where(function ($q) use ($dateStr) {
                $q->whereDate('updated_at', $dateStr)
                  ->orWhereDate('created_at', $dateStr);
            })
            ->count();

        $noShowsCount = Reservations::where('status', 'No Show')
            ->where(function ($q) use ($dateStr) {
                $q->whereDate('updated_at', $dateStr)
                  ->orWhereDate('check_in', $dateStr);
            })
            ->count();

        $totalRooms = Room::count();
        $occupancyRate = $totalRooms > 0 ? round(($occupiedRoomsCount / $totalRooms) * 100, 1) : 0;
        $adr = $occupiedRoomsCount > 0 ? round($roomRevenue / $occupiedRoomsCount, 2) : 0.0;
        $revpar = $totalRooms > 0 ? round($roomRevenue / $totalRooms, 2) : 0.0;

        return response()->json([
            'date' => $dateStr,
            'is_closed' => $savedAudit ? ($savedAudit->status === 'closed') : false,
            'saved_audit' => $savedAudit,
            'financials' => [
                'total_revenue' => round($totalRevenue, 2),
                'room_revenue' => round($roomRevenue, 2),
                'addons_revenue' => round($totalAddons, 2),
                'minibar_revenue' => round($totalMinibar, 2),
                'pos_revenue' => round($posRevenue, 2),
                'pos_orders_count' => $posOrders->count(),
                'expenses_total' => round($expensesTotal, 2),
                'expenses_count' => $dailyExpenses->count(),
                'net_profit' => $netProfit,
                'late_checkout_revenue' => round($totalLateCheckout, 2),
                'discount_total' => round($totalDiscount, 2),
                'cash_total' => round($cashTotal, 2),
                'online_total' => round($onlineTotal, 2),
                'expected_cash' => round($cashTotal, 2),
                'actual_cash_counted' => $savedAudit ? (float) $savedAudit->actual_cash_counted : null,
                'cash_variance' => $savedAudit ? (float) $savedAudit->cash_variance : null,
                'adr' => $adr,
                'revpar' => $revpar,
            ],
            'operations' => [
                'checkins_count' => $checkinsCount,
                'checkouts_count' => $checkoutsCount,
                'occupied_rooms_count' => $occupiedRoomsCount,
                'cancellations_count' => $cancellationsCount,
                'no_shows_count' => $noShowsCount,
                'total_rooms' => $totalRooms,
                'occupancy_rate' => $occupancyRate,
            ],
            'transactions' => $transactions->map(function ($res) {
                return [
                    'id' => $res->id,
                    'guest_name' => $res->guest?->name ?? 'Guest #' . $res->guest_id,
                    'guest_phone' => $res->guest?->phone ?? '—',
                    'room_number' => $res->room?->number ?? $res->room_id,
                    'room_type' => $res->room?->type ?? 'Room',
                    'check_in' => $res->check_in,
                    'check_out' => $res->check_out,
                    'status' => $res->status,
                    'total' => (float) $res->total,
                    'effective_total' => round((float) $res->total + (float) ($res->minibar_charges ?? 0) + (float) ($res->late_checkout_fee ?? 0), 2),
                    'minibar_charges' => (float) ($res->minibar_charges ?? 0),
                    'late_checkout_fee' => (float) ($res->late_checkout_fee ?? 0),
                    'consumption_details' => is_array($res->consumption_details) ? $res->consumption_details : [],
                    'payment_method' => (!empty($res->payment_md5) || strcasecmp((string) ($res->settlement_payment_method ?? ''), 'Bakong KHQR') === 0) ? 'Bakong KHQR' : 'Cash',
                    'add_ons' => is_array($res->add_ons) ? $res->add_ons : [],
                    'coupon_code' => $res->coupon_code,
                    'discount_amount' => (float) $res->discount_amount,
                ];
            }),
        ]);
    }

    public function closeNightAudit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'actual_cash_counted' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'reopen' => 'nullable|boolean',
        ]);

        $dateStr = Carbon::parse($validated['date'])->toDateString();
        $user = auth('api')->user();

        // Calculate expected live numbers
        $transactions = Reservations::where(function ($q) use ($dateStr) {
                $q->whereDate('check_in', $dateStr)
                  ->orWhereDate('created_at', $dateStr)
                  ->orWhereDate('settled_at', $dateStr)
                  ->orWhereDate('actual_checkout_at', $dateStr);
            })
            ->where('status', '!=', 'Cancelled')
            ->get();

        $totalRevenue = 0.0;
        $roomRevenue = 0.0;
        $totalAddons = 0.0;
        $totalMinibar = 0.0;
        $totalLateCheckout = 0.0;
        $discountTotal = (float) $transactions->sum('discount_amount');
        $cashTotal = 0.0;
        $onlineTotal = 0.0;

        foreach ($transactions as $res) {
            $baseTotal = (float) $res->total;
            $minibar = (float) ($res->minibar_charges ?? 0);
            $lateFee = (float) ($res->late_checkout_fee ?? 0);

            $addonsForRes = 0.0;
            if (is_array($res->add_ons)) {
                foreach ($res->add_ons as $addon) {
                    $price = (float) ($addon['price'] ?? 0);
                    $qty = max(1, (int) ($addon['qty'] ?? 1));
                    $addonsForRes += $price * $qty;
                }
            }

            $roomOnly = max(0, $baseTotal - $addonsForRes);
            $effectiveTotal = $baseTotal + $minibar + $lateFee;

            $roomRevenue += $roomOnly;
            $totalAddons += $addonsForRes;
            $totalMinibar += $minibar;
            $totalLateCheckout += $lateFee;
            $totalRevenue += $effectiveTotal;

            if (!empty($res->payment_md5) || strcasecmp((string) ($res->settlement_payment_method ?? ''), 'Bakong KHQR') === 0) {
                $onlineTotal += $effectiveTotal;
            } else {
                $cashTotal += $effectiveTotal;
            }
        }

        $checkinsCount = Reservations::whereDate('check_in', $dateStr)
            ->whereIn('status', ['Confirmed', 'Checked In', 'Checked Out'])
            ->count();
        $checkoutsCount = Reservations::whereDate('check_out', $dateStr)
            ->where('status', 'Checked Out')
            ->count();
        $occupiedCount = Reservations::where('check_in', '<=', $dateStr)
            ->where('check_out', '>', $dateStr)
            ->whereIn('status', ['Checked In', 'Confirmed'])
            ->count();
        $cancellationsCount = Reservations::where('status', 'Cancelled')
            ->where(function ($q) use ($dateStr) {
                $q->whereDate('updated_at', $dateStr)
                  ->orWhereDate('created_at', $dateStr);
            })
            ->count();

        $noShowsCount = Reservations::where('status', 'No Show')
            ->where(function ($q) use ($dateStr) {
                $q->whereDate('updated_at', $dateStr)
                  ->orWhereDate('check_in', $dateStr);
            })
            ->count();

        $actualCash = (float) $validated['actual_cash_counted'];
        $variance = round($actualCash - $cashTotal, 2);
        $isReopen = !empty($validated['reopen']);

        $audit = DailyNightAudit::updateOrCreate(
            ['audit_date' => $dateStr],
            [
                'audited_by' => $user?->id,
                'audited_by_name' => $user?->name ?? 'Front Desk Cashier',
                'total_revenue' => $totalRevenue,
                'room_revenue' => $roomRevenue,
                'addons_revenue' => $totalAddons,
                'discount_total' => $discountTotal,
                'cash_total' => $cashTotal,
                'online_total' => $onlineTotal,
                'actual_cash_counted' => $actualCash,
                'cash_variance' => $variance,
                'checkins_count' => $checkinsCount,
                'checkouts_count' => $checkoutsCount,
                'occupied_rooms_count' => $occupiedCount,
                'cancellations_count' => $cancellationsCount,
                'status' => $isReopen ? 'open' : 'closed',
                'notes' => $validated['notes'] ?? null,
                'closed_at' => $isReopen ? null : now(),
            ]
        );

        if (!$isReopen && $request->input('send_telegram', true)) {
            try {
                $this->telegramController->sendNightAuditNotification($audit);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to dispatch night audit telegram: ' . $e->getMessage());
            }
        }

        return response()->json([
            'message' => $isReopen ? 'Night audit reopened successfully' : 'Night audit closed and locked successfully',
            'audit' => $audit,
        ]);
    }

    public function sendNightAuditTelegram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
        ]);

        $dateStr = Carbon::parse($validated['date'])->toDateString();
        $audit = DailyNightAudit::whereDate('audit_date', $dateStr)->first();

        if (!$audit) {
            // Generate live audit snapshot for that day
            $req = new Request(['date' => $dateStr]);
            $liveData = $this->nightAudit($req)->getData(true);
            $user = auth('api')->user();

            $financials = $liveData['financials'] ?? [];
            $operations = $liveData['operations'] ?? [];

            $audit = new DailyNightAudit([
                'audit_date' => $dateStr,
                'audited_by' => $user?->id,
                'audited_by_name' => $user?->name ?? 'Front Desk Staff',
                'total_revenue' => (float) ($financials['total_revenue'] ?? 0),
                'room_revenue' => (float) ($financials['room_revenue'] ?? 0),
                'addons_revenue' => (float) ($financials['addons_revenue'] ?? 0),
                'discount_total' => (float) ($financials['discount_total'] ?? 0),
                'cash_total' => (float) ($financials['cash_total'] ?? 0),
                'online_total' => (float) ($financials['online_total'] ?? 0),
                'actual_cash_counted' => (float) ($financials['expected_cash'] ?? 0),
                'cash_variance' => 0.0,
                'checkins_count' => (int) ($operations['checkins_count'] ?? 0),
                'checkouts_count' => (int) ($operations['checkouts_count'] ?? 0),
                'occupied_rooms_count' => (int) ($operations['occupied_rooms_count'] ?? 0),
                'cancellations_count' => (int) ($operations['cancellations_count'] ?? 0),
                'status' => 'provisional',
                'notes' => 'Provisional audit dispatch requested via Admin Portal',
                'closed_at' => now(),
            ]);
        }

        $sent = $this->telegramController->sendNightAuditNotification($audit);

        return response()->json([
            'message' => 'Daily Night Audit report dispatched to Telegram channel successfully',
            'sent' => $sent,
            'audit_date' => $dateStr,
        ]);
    }

    public function schedulerInfo(): JsonResponse
    {
        $lastClosedAudit = DailyNightAudit::where('status', 'closed')->orderByDesc('audit_date')->first();
        $todayStr = Carbon::today()->toDateString();
        $isTodayAudited = DailyNightAudit::whereDate('audit_date', $todayStr)->where('status', 'closed')->exists();
        $recentRuns = DailyNightAudit::orderByDesc('audit_date')->limit(5)->get();

        return response()->json([
            'scheduler' => [
                'cron_schedule' => 'Daily at 23:59:00',
                'command' => 'php artisan audit:telegram-dispatch',
                'is_active' => true,
                'timezone' => config('app.timezone', 'Asia/Phnom_Penh'),
            ],
            'today_date' => $todayStr,
            'is_today_audited' => $isTodayAudited,
            'last_closed_audit' => $lastClosedAudit,
            'next_scheduled_run' => Carbon::today()->setTime(23, 59, 0)->toDateTimeString(),
            'recent_runs' => $recentRuns,
        ]);
    }

    public function nightAuditHistory(Request $request): JsonResponse
    {
        $query = DailyNightAudit::with('auditor')->orderByDesc('audit_date');

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('audit_date', [$request->start_date, $request->end_date]);
        }

        $perPage = min(50, max(5, (int) $request->query('per_page', 10)));
        $audits = $query->paginate($perPage);

        $totalRevenueAll = DailyNightAudit::sum('total_revenue');
        $closedCount = DailyNightAudit::where('status', 'closed')->count();
        $totalDays = DailyNightAudit::count();
        $avgOccupancy = $totalDays > 0 ? round(DailyNightAudit::avg('occupied_rooms_count'), 1) : 0;

        return response()->json([
            'audits' => $audits,
            'stats' => [
                'total_audits' => $totalDays,
                'closed_audits' => $closedCount,
                'total_revenue_recorded' => round($totalRevenueAll, 2),
                'avg_occupied_rooms' => $avgOccupancy,
            ]
        ]);
    }

    public function runAutomatedNightAudit(Request $request): JsonResponse
    {
        $dateStr = $request->input('date') ?: Carbon::today()->toDateString();
        $user = auth('api')->user();

        // 1. Auto-cancel expired/no-show pending reservations past their check-in date
        $expiredCount = Reservations::where('status', 'Pending')
            ->whereDate('check_in', '<', $dateStr)
            ->update([
                'status' => 'Cancelled'
            ]);

        // 2. Compile live financials
        $req = new Request(['date' => $dateStr]);
        $liveData = $this->nightAudit($req)->getData(true);
        $financials = $liveData['financials'] ?? [];
        $operations = $liveData['operations'] ?? [];

        // 3. Save or update closed night audit record
        $audit = DailyNightAudit::updateOrCreate(
            ['audit_date' => $dateStr],
            [
                'audited_by' => $user?->id,
                'audited_by_name' => $user ? "{$user->name} (Automated Scheduler Trigger)" : 'Automated Midnight Scheduler',
                'total_revenue' => (float) ($financials['total_revenue'] ?? 0),
                'room_revenue' => (float) ($financials['room_revenue'] ?? 0),
                'addons_revenue' => (float) ($financials['addons_revenue'] ?? 0),
                'discount_total' => (float) ($financials['discount_total'] ?? 0),
                'cash_total' => (float) ($financials['cash_total'] ?? 0),
                'online_total' => (float) ($financials['online_total'] ?? 0),
                'actual_cash_counted' => (float) ($financials['expected_cash'] ?? 0),
                'cash_variance' => 0.0,
                'checkins_count' => (int) ($operations['checkins_count'] ?? 0),
                'checkouts_count' => (int) ($operations['checkouts_count'] ?? 0),
                'occupied_rooms_count' => (int) ($operations['occupied_rooms_count'] ?? 0),
                'cancellations_count' => (int) ($operations['cancellations_count'] ?? 0),
                'status' => 'closed',
                'notes' => 'Executed via Automated Midnight Night-Audit Scheduler. Stale pending bookings cleaned: ' . $expiredCount,
                'closed_at' => now(),
            ]
        );

        // 4. Dispatch Telegram report
        $sentTelegram = false;
        try {
            $sentTelegram = $this->telegramController->sendNightAuditNotification($audit);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Telegram night audit dispatch failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'Automated Midnight Night-Audit executed successfully! 🌙',
            'audit' => $audit,
            'expired_cleaned_count' => $expiredCount,
            'telegram_sent' => $sentTelegram,
            'timestamp' => now()->toDateTimeString(),
        ]);
    }

    public function occupancyForecast(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 7);
        $days = max(3, min(30, $days));
        $startStr = $request->query('start_date', Carbon::today()->toDateString());
        $startDate = Carbon::parse($startStr)->startOfDay();
        $endDate = $startDate->copy()->addDays($days - 1)->endOfDay();

        $rooms = Room::select(['id', 'type'])->get();
        $totalRooms = $rooms->count();
        $roomTypes = $rooms->groupBy('type');

        // Fetch active reservations intersecting the forecast window
        $reservations = Reservations::select(['id', 'room_id', 'check_in', 'check_out', 'total', 'status'])
            ->where('status', '!=', 'Cancelled')
            ->where('check_in', '<=', $endDate->toDateString())
            ->where('check_out', '>=', $startDate->toDateString())
            ->get();

        $dailyForecast = [];
        $totalProjectedRevenue = 0.0;
        $totalArrivals = 0;
        $totalOccupiedDays = 0;
        $peakDay = null;
        $lowestDay = null;
        $maxOccupancy = -1;
        $minOccupancy = 999;

        for ($i = 0; $i < $days; $i++) {
            $currentDate = $startDate->copy()->addDays($i);
            $dateStr = $currentDate->toDateString();

            // Find reservations active on this night (check_in <= date and check_out > date)
            $activeOnNight = $reservations->filter(function ($res) use ($dateStr) {
                return $res->check_in <= $dateStr && $res->check_out > $dateStr;
            });

            // Arrivals on this day
            $arrivals = $reservations->filter(function ($res) use ($dateStr) {
                return $res->check_in === $dateStr;
            });

            // Departures on this day
            $departures = $reservations->filter(function ($res) use ($dateStr) {
                return $res->check_out === $dateStr;
            });

            $occupiedCount = $activeOnNight->count();
            $occupancyRate = $totalRooms > 0 ? round(($occupiedCount / $totalRooms) * 100, 1) : 0.0;

            // Compute projected revenue for this day
            $dailyRevenue = 0.0;
            foreach ($activeOnNight as $res) {
                $nights = max(1, Carbon::parse($res->check_in)->diffInDays(Carbon::parse($res->check_out)));
                $dailyRevenue += (float) $res->total / $nights;
            }
            $dailyRevenue = round($dailyRevenue, 2);
            $totalProjectedRevenue += $dailyRevenue;
            $totalArrivals += $arrivals->count();
            $totalOccupiedDays += $occupiedCount;

            // Demand level classification
            if ($occupancyRate >= 90) {
                $demandLevel = 'peak';
                $recommendation = 'Peak Demand: Consider minimum 2-night stay restriction and premium pricing (+20%).';
            } elseif ($occupancyRate >= 75) {
                $demandLevel = 'high';
                $recommendation = 'Strong Demand: Good booking pace. Optimize rates (+10%) for remaining rooms.';
            } elseif ($occupancyRate >= 50) {
                $demandLevel = 'moderate';
                $recommendation = 'Steady Occupancy: Standard market pricing recommended.';
            } else {
                $demandLevel = 'low';
                $recommendation = 'Low Occupancy: Recommended promotional rate or special meal package offer.';
            }

            // Room type breakdown for this date
            $typeBreakdown = [];
            foreach ($roomTypes as $type => $roomsOfType) {
                $typeTotal = $roomsOfType->count();
                $typeOccupied = $activeOnNight->filter(function ($r) use ($roomsOfType) {
                    return $roomsOfType->contains('id', $r->room_id);
                })->count();
                $typeRate = $typeTotal > 0 ? round(($typeOccupied / $typeTotal) * 100, 1) : 0;
                $typeBreakdown[] = [
                    'type' => $type,
                    'total' => $typeTotal,
                    'occupied' => $typeOccupied,
                    'available' => max(0, $typeTotal - $typeOccupied),
                    'occupancy_rate' => $typeRate,
                ];
            }

            $dayData = [
                'date' => $dateStr,
                'day_name' => $currentDate->format('D'),
                'full_day' => $currentDate->format('l'),
                'formatted_date' => $currentDate->format('M d'),
                'is_today' => $currentDate->isToday(),
                'is_weekend' => $currentDate->isWeekend(),
                'total_rooms' => $totalRooms,
                'occupied_rooms' => $occupiedCount,
                'available_rooms' => max(0, $totalRooms - $occupiedCount),
                'occupancy_rate' => $occupancyRate,
                'projected_revenue' => $dailyRevenue,
                'arrivals_count' => $arrivals->count(),
                'departures_count' => $departures->count(),
                'demand_level' => $demandLevel,
                'recommendation' => $recommendation,
                'room_types' => $typeBreakdown,
            ];

            if ($occupancyRate > $maxOccupancy) {
                $maxOccupancy = $occupancyRate;
                $peakDay = $dayData;
            }
            if ($occupancyRate < $minOccupancy) {
                $minOccupancy = $occupancyRate;
                $lowestDay = $dayData;
            }

            $dailyForecast[] = $dayData;
        }

        $averageOccupancy = ($totalRooms * $days) > 0 ? round(($totalOccupiedDays / ($totalRooms * $days)) * 100, 1) : 0.0;

        return response()->json([
            'window' => [
                'days' => $days,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => [
                'total_rooms' => $totalRooms,
                'average_occupancy' => $averageOccupancy,
                'total_projected_revenue' => round($totalProjectedRevenue, 2),
                'total_expected_arrivals' => $totalArrivals,
                'peak_day' => $peakDay ? [
                    'date' => $peakDay['date'],
                    'label' => $peakDay['day_name'] . ' ' . $peakDay['formatted_date'],
                    'occupancy_rate' => $peakDay['occupancy_rate'],
                ] : null,
                'lowest_day' => $lowestDay ? [
                    'date' => $lowestDay['date'],
                    'label' => $lowestDay['day_name'] . ' ' . $lowestDay['formatted_date'],
                    'occupancy_rate' => $lowestDay['occupancy_rate'],
                ] : null,
            ],
            'daily_forecast' => $dailyForecast,
        ]);
    }
}
