<?php

namespace Database\Seeders;

use App\Models\AddonService;
use App\Models\CmsAmenity;
use App\Models\CmsGallery;
use App\Models\ConciergeService;
use App\Models\Integration;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FullProjectSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        $this->seedRolesAndPermissions($now);
        $this->seedSettings($now);
        $this->seedConciergeAndAddonServices();
        $this->enrichRooms($now);
        $this->seedCoupons($now);
        $this->seedSeasonalPricings($now);
        $this->seedReviews($now);
        $this->seedGuestServiceRequests($now);
        $this->seedRoomMaintenances($now);
        $this->seedLostAndFounds($now);
        $this->seedHotelExpenses($now);
        $this->seedFrontDeskShifts($now);
        $this->seedDailyNightAudits($now);
        $this->seedConciergeMessages($now);
        $this->seedPosOrders($now);
        $this->seedGuestWishlists($now);
        $this->seedActivityLogs($now);
    }

    private function seedRolesAndPermissions(Carbon $now): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('permission_roles')) {
            return;
        }

        $roles = [
            ['name' => 'Admin', 'code' => 'ADMIN', 'description' => 'System administrator role', 'status' => 1],
            ['name' => 'Manager', 'code' => 'MANAGER', 'description' => 'Department manager role', 'status' => 1],
            ['name' => 'Cashier', 'code' => 'CASHIER', 'description' => 'Receives payments and manages front desk drawer.', 'status' => 1],
            ['name' => 'Kitchen', 'code' => 'KITCHEN', 'description' => 'Manages in-room dining orders and menu availability.', 'status' => 1],
            ['name' => 'Maintenance', 'code' => 'MAINTENANCE', 'description' => 'Handles room repair work orders and out-of-order rooms.', 'status' => 1],
        ];

        foreach ($roles as $r) {
            $exists = DB::table('roles')->where('code', $r['code'])->exists();
            if (!$exists) {
                DB::table('roles')->insert(array_merge($r, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        $permissions = [
            ['name' => 'Dashboard.View', 'group' => 'dashboard_management', 'is_menu_web' => 1, 'web_route_key' => '/dashboard'],
            ['name' => 'Reservations.View', 'group' => 'reservation_management', 'is_menu_web' => 1, 'web_route_key' => '/reservations'],
            ['name' => 'Rooms.View', 'group' => 'room_management', 'is_menu_web' => 1, 'web_route_key' => '/rooms'],
            ['name' => 'Housekeeping.View', 'group' => 'housekeeping_management', 'is_menu_web' => 1, 'web_route_key' => '/housekeeping'],
            ['name' => 'Kitchen.View', 'group' => 'kitchen_management', 'is_menu_web' => 1, 'web_route_key' => '/kitchen'],
            ['name' => 'Maintenance.View', 'group' => 'maintenance_management', 'is_menu_web' => 1, 'web_route_key' => '/maintenance'],
            ['name' => 'Guests.View', 'group' => 'guest_management', 'is_menu_web' => 1, 'web_route_key' => '/guests'],
            ['name' => 'Historys.View', 'group' => 'history_management', 'is_menu_web' => 1, 'web_route_key' => '/historys'],
            ['name' => 'Reviews.View', 'group' => 'review_management', 'is_menu_web' => 1, 'web_route_key' => '/reviews'],
            ['name' => 'ActivityLogs.View', 'group' => 'activity_management', 'is_menu_web' => 1, 'web_route_key' => '/activity-logs'],
            ['name' => 'Coupons.View', 'group' => 'coupon_management', 'is_menu_web' => 1, 'web_route_key' => '/coupons'],
            ['name' => 'Reports.View', 'group' => 'report_management', 'is_menu_web' => 1, 'web_route_key' => '/reports'],
            ['name' => 'User.View', 'group' => 'user_management', 'is_menu_web' => 1, 'web_route_key' => '/user'],
            ['name' => 'Role.View', 'group' => 'role_management', 'is_menu_web' => 1, 'web_route_key' => '/role'],
            ['name' => 'Permission.View', 'group' => 'permission_management', 'is_menu_web' => 1, 'web_route_key' => '/permission'],
            ['name' => 'Settings.View', 'group' => 'settings_management', 'is_menu_web' => 1, 'web_route_key' => '/settings'],
        ];

        foreach ($permissions as $p) {
            $exists = DB::table('permissions')->where('name', $p['name'])->exists();
            if (!$exists) {
                DB::table('permissions')->insert(array_merge($p, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // Grant all permissions to ADMIN role
        $adminRole = DB::table('roles')->where('code', 'ADMIN')->first();
        if ($adminRole) {
            $allPermissionIds = DB::table('permissions')->pluck('id');
            foreach ($allPermissionIds as $permId) {
                $linked = DB::table('permission_roles')
                    ->where('role_id', $adminRole->id)
                    ->where('permission_id', $permId)
                    ->exists();
                if (!$linked) {
                    DB::table('permission_roles')->insert([
                        'role_id' => $adminRole->id,
                        'permission_id' => $permId,
                    ]);
                }
            }
        }
    }

    private function seedSettings(Carbon $now): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        $settings = [
            'hotel_name' => 'Battambang Hotel',
            'contact_email' => 'viphathphang7@gmail.com',
            'phone_number' => '+855 96 361 2863',
            'address' => 'City Center, Battambang, Cambodia',
            'currency' => 'USD',
            'exchange_rate_khr' => '4100',
            'timezone' => 'UTC+07:00 Phnom Penh',
            'check_in_time' => '14:00',
            'check_out_time' => '12:00',
            'enable_dark_mode' => '1',
        ];

        foreach ($settings as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'updated_at' => $now]
            );
        }
    }

    private function seedConciergeAndAddonServices(): void
    {
        if (Schema::hasTable('concierge_services')) {
            ConciergeService::ensureDefaults();
        }
        if (Schema::hasTable('addon_services')) {
            AddonService::ensureDefaults();
        }
        if (Schema::hasTable('cms_galleries')) {
            CmsGallery::ensureDefaults();
        }
        if (Schema::hasTable('cms_amenities')) {
            CmsAmenity::ensureDefaults();
        }
        if (Schema::hasTable('integrations')) {
            Integration::current();
        }
    }

    private function enrichRooms(Carbon $now): void
    {
        if (!Schema::hasTable('rooms')) {
            return;
        }

        $rooms = DB::table('rooms')->get();
        foreach ($rooms as $room) {
            $updates = [];
            if (Schema::hasColumn('rooms', 'description') && empty($room->description)) {
                $updates['description'] = "Spacious {$room->type} room on the {$room->floor} featuring modern Khmer-inspired decor, high-speed Wi-Fi, air conditioning, and private en-suite bathroom.";
            }
            if (Schema::hasColumn('rooms', 'amenities') && empty($room->amenities)) {
                $updates['amenities'] = json_encode(['Free Wi-Fi', 'Air Conditioning', 'Smart TV', 'Minibar', '24/7 Room Service']);
            }
            if (Schema::hasColumn('rooms', 'title_km') && empty($room->title_km)) {
                $updates['title_km'] = "បន្ទប់ {$room->type} #{$room->number}";
            }
            if (Schema::hasColumn('rooms', 'description_km') && empty($room->description_km)) {
                $updates['description_km'] = "បន្ទប់ {$room->type} ដ៏ប្រណិតនៅ {$room->floor} បំពាក់ដោយ Wi-Fi ល្បឿនលឿន ម៉ាស៊ីនត្រជាក់ ទូរទស្សន៍ និងបរិក្ខារទំនើប។";
            }
            if (!empty($updates)) {
                $updates['updated_at'] = $now;
                DB::table('rooms')->where('id', $room->id)->update($updates);
            }
        }
    }

    private function seedCoupons(Carbon $now): void
    {
        if (!Schema::hasTable('coupons') || DB::table('coupons')->count() > 0) {
            return;
        }

        DB::table('coupons')->insert([
            [
                'code' => 'WELCOME10',
                'type' => 'percentage',
                'value' => 10.00,
                'min_spend' => 10.00,
                'max_discount' => 25.00,
                'start_date' => $now->copy()->subDays(10)->toDateString(),
                'end_date' => $now->copy()->addMonths(6)->toDateString(),
                'usage_limit' => 200,
                'used_count' => 12,
                'is_active' => true,
                'description' => '10% Welcome discount for new guests.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'SUMMER20',
                'type' => 'percentage',
                'value' => 20.00,
                'min_spend' => 50.00,
                'max_discount' => 60.00,
                'start_date' => $now->copy()->subDays(5)->toDateString(),
                'end_date' => $now->copy()->addMonths(3)->toDateString(),
                'usage_limit' => 100,
                'used_count' => 5,
                'is_active' => true,
                'description' => '20% Seasonal getaway promo.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'VIP15',
                'type' => 'fixed',
                'value' => 15.00,
                'min_spend' => 40.00,
                'max_discount' => 15.00,
                'start_date' => $now->toDateString(),
                'end_date' => $now->copy()->addYear()->toDateString(),
                'usage_limit' => 50,
                'used_count' => 2,
                'is_active' => true,
                'description' => '$15 off for VIP & returning guests.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    private function seedSeasonalPricings(Carbon $now): void
    {
        if (!Schema::hasTable('seasonal_pricings') || DB::table('seasonal_pricings')->count() > 0) {
            return;
        }

        DB::table('seasonal_pricings')->insert([
            [
                'name' => 'Weekend Rate Adjustment',
                'type' => 'weekend',
                'room_type' => null,
                'room_id' => null,
                'start_date' => null,
                'end_date' => null,
                'days_of_week' => json_encode([5, 6]),
                'adjustment_type' => 'percentage',
                'adjustment_value' => 15.00,
                'priority' => 1,
                'is_active' => true,
                'description' => 'Friday & Saturday +15% weekend rate.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Khmer New Year Peak Season',
                'type' => 'holiday',
                'room_type' => 'Suite',
                'room_id' => null,
                'start_date' => $now->copy()->addMonths(2)->startOfMonth()->toDateString(),
                'end_date' => $now->copy()->addMonths(2)->startOfMonth()->addDays(7)->toDateString(),
                'days_of_week' => null,
                'adjustment_type' => 'percentage',
                'adjustment_value' => 25.00,
                'priority' => 10,
                'is_active' => true,
                'description' => 'Peak holiday pricing for Suites.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    private function seedReviews(Carbon $now): void
    {
        if (!Schema::hasTable('reviews') || DB::table('reviews')->count() > 0) {
            return;
        }

        $reservations = DB::table('reservations')->take(4)->get();
        $comments = [
            'Very clean room, friendly front desk staff, and great location in Battambang!',
            'Quiet atmosphere and fast Wi-Fi. Will definitely stay here again.',
            'Comfortable bed and quick room service delivery. Highly recommended.',
            'Great value for money and smooth check-in experience.',
        ];

        foreach ($reservations as $idx => $res) {
            DB::table('reviews')->insert([
                'reservation_id' => $res->id,
                'guest_id' => $res->guest_id,
                'room_id' => $res->room_id,
                'rating' => $idx === 2 ? 4 : 5,
                'comment' => $comments[$idx % count($comments)],
                'created_at' => $now->copy()->subDays($idx + 1),
                'updated_at' => $now->copy()->subDays($idx + 1),
            ]);
        }
    }

    private function seedGuestServiceRequests(Carbon $now): void
    {
        if (!Schema::hasTable('guest_service_requests') || DB::table('guest_service_requests')->count() > 0) {
            return;
        }

        $reservations = DB::table('reservations')->take(3)->get();
        $user = DB::table('users')->first();
        if ($reservations->isEmpty()) {
            return;
        }

        $samples = [
            ['type' => 'cleaning', 'title' => 'Daily Room Cleaning', 'details' => 'Please clean room around 2:00 PM.', 'status' => 'pending'],
            ['type' => 'amenities', 'title' => 'Extra Towels & Drinking Water', 'details' => '2 bath towels and 2 bottles of water.', 'status' => 'in_progress'],
            ['type' => 'maintenance', 'title' => 'AC Remote Battery Check', 'details' => 'AC remote display is dim.', 'status' => 'completed'],
        ];

        foreach ($reservations as $idx => $res) {
            $sample = $samples[$idx % count($samples)];
            DB::table('guest_service_requests')->insert([
                'reservation_id' => $res->id,
                'guest_id' => $res->guest_id,
                'room_id' => $res->room_id,
                'type' => $sample['type'],
                'title' => $sample['title'],
                'details' => $sample['details'],
                'status' => $sample['status'],
                'handled_by' => $sample['status'] !== 'pending' ? $user?->id : null,
                'handled_by_name' => $sample['status'] !== 'pending' ? $user?->name : null,
                'completed_at' => $sample['status'] === 'completed' ? $now->copy()->subHours(3) : null,
                'created_at' => $now->copy()->subHours(5 - $idx),
                'updated_at' => $now,
            ]);
        }
    }

    private function seedRoomMaintenances(Carbon $now): void
    {
        if (!Schema::hasTable('room_maintenances') || DB::table('room_maintenances')->count() > 0) {
            return;
        }

        $rooms = DB::table('rooms')->take(3)->get();
        $user = DB::table('users')->first();
        if ($rooms->isEmpty()) {
            return;
        }

        $tickets = [
            ['title' => 'AC Filter Cleaning', 'category' => 'HVAC / AC', 'priority' => 'medium', 'status' => 'reported', 'cost' => 15.00],
            ['title' => 'Bathroom Faucet Leak', 'category' => 'Plumbing', 'priority' => 'high', 'status' => 'in_progress', 'cost' => 25.00],
            ['title' => 'Replace Bedside Lamp Bulb', 'category' => 'Electrical', 'priority' => 'low', 'status' => 'completed', 'cost' => 8.00],
        ];

        foreach ($rooms as $idx => $room) {
            $t = $tickets[$idx % count($tickets)];
            DB::table('room_maintenances')->insert([
                'room_id' => $room->id,
                'title' => $t['title'],
                'category' => $t['category'],
                'priority' => $t['priority'],
                'status' => $t['status'],
                'description' => "Routine inspection and repair for Room #{$room->number}.",
                'technician_name' => 'Technician Team',
                'reported_by' => $user?->name ?? 'Front Desk',
                'cost' => $t['cost'],
                'expected_completion' => $now->copy()->addDays(1)->toDateString(),
                'resolved_at' => $t['status'] === 'completed' ? $now->copy()->subDay() : null,
                'resolved_by' => $t['status'] === 'completed' ? ($user?->name ?? 'Admin') : null,
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now,
            ]);
        }
    }

    private function seedLostAndFounds(Carbon $now): void
    {
        if (!Schema::hasTable('lost_and_founds') || DB::table('lost_and_founds')->count() > 0) {
            return;
        }

        $rooms = DB::table('rooms')->take(2)->get();
        $user = DB::table('users')->first();
        if ($rooms->isEmpty()) {
            return;
        }

        DB::table('lost_and_founds')->insert([
            [
                'room_id' => $rooms[0]->id,
                'item_name' => 'USB-C Phone Charger',
                'category' => 'Electronics',
                'found_date' => $now->copy()->subDays(2)->toDateString(),
                'found_by' => $user?->id,
                'location_stored' => 'Front Desk Locker #2',
                'status' => 'stored',
                'claimed_by_name' => null,
                'claimed_at' => null,
                'notes' => 'White fast-charger found near bedside table.',
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now,
            ],
            [
                'room_id' => $rooms->last()->id,
                'item_name' => 'Black Sunglasses',
                'category' => 'Accessories',
                'found_date' => $now->copy()->subDays(5)->toDateString(),
                'found_by' => $user?->id,
                'location_stored' => 'Lost & Found Cabinet',
                'status' => 'claimed',
                'claimed_by_name' => 'Viphath Kh',
                'claimed_at' => $now->copy()->subDays(3),
                'notes' => 'Guest picked up at reception.',
                'created_at' => $now->copy()->subDays(5),
                'updated_at' => $now->copy()->subDays(3),
            ],
        ]);
    }

    private function seedHotelExpenses(Carbon $now): void
    {
        if (!Schema::hasTable('hotel_expenses') || DB::table('hotel_expenses')->count() > 0) {
            return;
        }

        $user = DB::table('users')->first();

        DB::table('hotel_expenses')->insert([
            [
                'title' => 'Monthly Electricity Bill',
                'category' => 'utilities',
                'amount' => 320.00,
                'expense_date' => $now->copy()->subDays(4)->toDateString(),
                'notes' => 'Main hotel building electricity usage.',
                'recorded_by' => $user?->id,
                'recorded_by_name' => $user?->name ?? 'Admin',
                'created_at' => $now->copy()->subDays(4),
                'updated_at' => $now,
            ],
            [
                'title' => 'Housekeeping Cleaning Supplies',
                'category' => 'supplies',
                'amount' => 85.50,
                'expense_date' => $now->copy()->subDays(2)->toDateString(),
                'notes' => 'Detergent, toiletries, and fresh linens.',
                'recorded_by' => $user?->id,
                'recorded_by_name' => $user?->name ?? 'Admin',
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now,
            ],
        ]);
    }

    private function seedFrontDeskShifts(Carbon $now): void
    {
        if (!Schema::hasTable('front_desk_shifts') || DB::table('front_desk_shifts')->count() > 0) {
            return;
        }

        $user = DB::table('users')->first();
        if (!$user) {
            return;
        }

        DB::table('front_desk_shifts')->insert([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'shift_name' => 'Morning Shift (វេនព្រឹក)',
            'opened_at' => $now->copy()->subHours(8),
            'closed_at' => $now->copy()->subHours(1),
            'status' => 'closed',
            'opening_float_usd' => 100.00,
            'opening_float_khr' => 200000.00,
            'cash_collected_usd' => 150.00,
            'cash_refunded_usd' => 0.00,
            'khqr_collected_usd' => 85.00,
            'card_collected_usd' => 0.00,
            'total_revenue_usd' => 235.00,
            'expected_cash_usd' => 250.00,
            'actual_cash_usd' => 250.00,
            'actual_cash_khr' => 200000.00,
            'cash_variance_usd' => 0.00,
            'checkins_count' => 3,
            'checkouts_count' => 2,
            'transfers_count' => 0,
            'notes' => 'Balanced shift handover.',
            'created_at' => $now->copy()->subHours(8),
            'updated_at' => $now->copy()->subHours(1),
        ]);
    }

    private function seedDailyNightAudits(Carbon $now): void
    {
        if (!Schema::hasTable('daily_night_audits') || DB::table('daily_night_audits')->count() > 0) {
            return;
        }

        $user = DB::table('users')->first();

        DB::table('daily_night_audits')->insert([
            'audit_date' => $now->copy()->subDay()->toDateString(),
            'audited_by' => $user?->id,
            'audited_by_name' => $user?->name ?? 'Admin',
            'total_revenue' => 235.00,
            'room_revenue' => 195.00,
            'addons_revenue' => 40.00,
            'discount_total' => 10.00,
            'cash_total' => 150.00,
            'online_total' => 85.00,
            'actual_cash_counted' => 150.00,
            'cash_variance' => 0.00,
            'checkins_count' => 3,
            'checkouts_count' => 2,
            'occupied_rooms_count' => 5,
            'cancellations_count' => 0,
            'status' => 'closed',
            'notes' => 'All accounts reconciled.',
            'closed_at' => $now->copy()->subHours(12),
            'created_at' => $now->copy()->subDay(),
            'updated_at' => $now->copy()->subHours(12),
        ]);
    }

    private function seedConciergeMessages(Carbon $now): void
    {
        if (!Schema::hasTable('concierge_messages') || DB::table('concierge_messages')->count() > 0) {
            return;
        }

        $reservation = DB::table('reservations')->whereNotNull('room_id')->first();
        $room = $reservation ? DB::table('rooms')->where('id', $reservation->room_id)->first() : DB::table('rooms')->first();
        $guest = $reservation ? DB::table('guests')->where('id', $reservation->guest_id)->first() : DB::table('guests')->first();
        if (!$room) {
            return;
        }

        DB::table('concierge_messages')->insert([
            [
                'room_number' => $room->number,
                'reservation_id' => $reservation?->id,
                'guest_name' => $guest?->name ?? 'Guest',
                'sender' => 'guest',
                'staff_name' => null,
                'message' => 'Hello, could we get two extra bottles of drinking water?',
                'is_read' => true,
                'created_at' => $now->copy()->subMinutes(20),
                'updated_at' => $now->copy()->subMinutes(20),
            ],
            [
                'room_number' => $room->number,
                'reservation_id' => $reservation?->id,
                'guest_name' => $guest?->name ?? 'Guest',
                'sender' => 'reception',
                'staff_name' => 'Reception Desk',
                'message' => 'Sure! Our staff is bringing two bottles of water to your room now.',
                'is_read' => true,
                'created_at' => $now->copy()->subMinutes(18),
                'updated_at' => $now->copy()->subMinutes(18),
            ],
        ]);
    }

    private function seedPosOrders(Carbon $now): void
    {
        if (!Schema::hasTable('pos_orders') || !Schema::hasTable('pos_order_items') || DB::table('pos_orders')->count() > 0) {
            return;
        }

        $reservation = DB::table('reservations')->first();
        $room = $reservation ? DB::table('rooms')->where('id', $reservation->room_id)->first() : DB::table('rooms')->first();
        $guest = $reservation ? DB::table('guests')->where('id', $reservation->guest_id)->first() : DB::table('guests')->first();
        $posItems = Schema::hasTable('pos_items') ? DB::table('pos_items')->take(2)->get() : collect();

        if (!$room || $posItems->isEmpty()) {
            return;
        }

        $subtotal = 0;
        foreach ($posItems as $item) {
            $subtotal += (float) $item->price;
        }

        $orderId = DB::table('pos_orders')->insertGetId([
            'order_number' => 'ORD-' . strtoupper(substr(md5((string) $now->timestamp), 0, 6)),
            'reservation_id' => $reservation?->id,
            'guest_id' => $guest?->id,
            'room_number' => $room->number,
            'guest_name' => $guest?->name ?? 'Walk-in Guest',
            'order_source' => 'in_room_concierge',
            'status' => 'delivered',
            'payment_status' => 'charged_to_room',
            'subtotal' => $subtotal,
            'tax' => 0.00,
            'total' => $subtotal,
            'special_instructions' => 'Less ice please.',
            'delivered_at' => $now->copy()->subMinutes(30),
            'created_at' => $now->copy()->subHour(),
            'updated_at' => $now->copy()->subMinutes(30),
        ]);

        foreach ($posItems as $item) {
            DB::table('pos_order_items')->insert([
                'order_id' => $orderId,
                'pos_item_id' => $item->id,
                'item_name' => $item->name,
                'price' => $item->price,
                'quantity' => 1,
                'subtotal' => $item->price,
                'notes' => null,
                'created_at' => $now->copy()->subHour(),
                'updated_at' => $now->copy()->subHour(),
            ]);
        }
    }

    private function seedGuestWishlists(Carbon $now): void
    {
        if (!Schema::hasTable('guest_wishlists') || DB::table('guest_wishlists')->count() > 0) {
            return;
        }

        $guest = DB::table('guests')->first();
        $rooms = DB::table('rooms')->take(3)->get();
        if (!$guest || $rooms->isEmpty()) {
            return;
        }

        foreach ($rooms as $room) {
            DB::table('guest_wishlists')->insertOrIgnore([
                'guest_id' => $guest->id,
                'room_id' => $room->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function seedActivityLogs(Carbon $now): void
    {
        if (!Schema::hasTable('activity_logs') || DB::table('activity_logs')->count() > 0) {
            return;
        }

        $user = DB::table('users')->first();
        DB::table('activity_logs')->insert([
            [
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'System',
                'method' => 'POST',
                'path' => 'api/db/seed',
                'action' => 'created',
                'subject' => 'FullProjectSeeder',
                'payload' => json_encode(['seeded' => true]),
                'status_code' => 200,
                'ip' => '127.0.0.1',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }
}
