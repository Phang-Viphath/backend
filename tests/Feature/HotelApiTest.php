<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Guests;
use App\Models\Historys;
use App\Models\Reservations;
use App\Models\Review;
use App\Models\Room;
use App\Models\User;
use App\Notifications\GuestResetPasswordNotification;
use App\Notifications\ReservationStatusNotification;
use App\Services\BakongPaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\TestCase;

class HotelApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-21 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- helpers

    private function makeGuest(string $email = 'guest@example.com', string $password = 'secret123'): Guests
    {
        return Guests::create([
            'name' => 'Test Guest',
            'email' => $email,
            'password' => Hash::make($password),
            'phone' => '012345678',
        ]);
    }

    private function makeAdmin(): User
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $roleId = \Illuminate\Support\Facades\DB::table('roles')->where('code', 'ADMIN')->value('id');
        if (!$roleId) {
            $roleId = \Illuminate\Support\Facades\DB::table('roles')->insertGetId([
                'name' => 'Admin',
                'code' => 'ADMIN',
                'description' => 'System Administrator',
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        \Illuminate\Support\Facades\DB::table('user_role')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
        ]);

        return $user;
    }

    private function makeRoom(array $attrs = []): Room
    {
        static $n = 100;
        return Room::create(array_merge([
            'number' => (string) $n++,
            'type' => 'Deluxe',
            'floor' => '1',
            'capacity' => 2,
            'price' => 50,
            'status' => 'available',
        ], $attrs));
    }

    private function guestHeaders(Guests $guest): array
    {
        return ['Authorization' => 'Bearer ' . auth('guest')->login($guest), 'Accept' => 'application/json'];
    }

    private function adminHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . auth('api')->login($user), 'Accept' => 'application/json'];
    }

    private function makeReservation(Guests $guest, Room $room, string $status = 'Pending', array $attrs = []): Reservations
    {
        return Reservations::create(array_merge([
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'check_in' => '2026-12-01',
            'check_out' => '2026-12-03',
            'status' => $status,
            'total' => 100,
        ], $attrs));
    }

    private function mockBakong(?string $error): void
    {
        $mock = Mockery::mock(BakongPaymentService::class);
        $mock->shouldReceive('validatePaymentFor')->andReturn($error);
        $this->app->instance(BakongPaymentService::class, $mock);
    }

    // ---------------------------------------------------------------- guest auth

    public function test_guest_login_returns_token_and_wrong_password_fails(): void
    {
        $this->makeGuest();

        $this->postJson('/api/public/guests/login', ['email' => 'guest@example.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonStructure(['guest' => ['id', 'email'], 'token']);

        $this->postJson('/api/public/guests/login', ['email' => 'guest@example.com', 'password' => 'wrong'])
            ->assertStatus(401);
    }

    public function test_guest_signup_returns_token(): void
    {
        $this->postJson('/api/public/guests', [
            'name' => 'New', 'email' => 'new@example.com', 'password' => 'secret123',
        ])->assertCreated()->assertJsonStructure(['guest', 'token']);
    }

    public function test_guest_routes_require_guest_token(): void
    {
        $this->getJson('/api/public/reservations/history')->assertStatus(401);
        $this->postJson('/api/public/reservations', [])->assertStatus(401);

        // An admin token is not a guest token.
        $this->getJson('/api/public/reservations/history', $this->adminHeaders($this->makeAdmin()))
            ->assertStatus(401);
    }

    public function test_guest_token_cannot_access_admin_routes(): void
    {
        $guest = $this->makeGuest();
        $this->getJson('/api/reservations', $this->guestHeaders($guest))->assertStatus(401);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->makeGuest();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/public/guests/login', ['email' => 'guest@example.com', 'password' => 'bad']);
        }
        $this->postJson('/api/public/guests/login', ['email' => 'guest@example.com', 'password' => 'bad'])
            ->assertStatus(429);
    }

    // ---------------------------------------------------------------- reservations

    public function test_public_booking_uses_token_guest_and_is_pending(): void
    {
        $guest = $this->makeGuest();
        $other = $this->makeGuest('other@example.com');
        $room = $this->makeRoom(['price' => 40]);

        $res = $this->postJson('/api/public/reservations', [
            'guest_id' => $other->id, // must be ignored
            'room_id' => $room->id,
            'check_in' => '2026-12-01',
            'check_out' => '2026-12-04',
            'status' => 'Confirmed',   // must be ignored
        ], $this->guestHeaders($guest));

        $res->assertCreated()
            ->assertJsonPath('guest_id', $guest->id)
            ->assertJsonPath('status', 'Pending');
        $this->assertEquals(120.0, (float) $res->json('total'));
        $this->assertSame(1, Historys::where('guest_id', $guest->id)->count());
        Notification::assertSentTo($guest, ReservationStatusNotification::class);
    }

    public function test_overlapping_booking_is_rejected(): void
    {
        $guest = $this->makeGuest();
        $room = $this->makeRoom();
        $this->makeReservation($guest, $room, 'Confirmed');

        $this->postJson('/api/public/reservations', [
            'room_id' => $room->id, 'check_in' => '2026-12-02', 'check_out' => '2026-12-05',
        ], $this->guestHeaders($guest))->assertStatus(422);
    }

    public function test_history_only_shows_own_reservations(): void
    {
        $guest = $this->makeGuest();
        $other = $this->makeGuest('other@example.com');
        $this->makeReservation($guest, $this->makeRoom());
        $this->makeReservation($other, $this->makeRoom());

        $res = $this->getJson('/api/public/reservations/history?guest_id=' . $other->id, $this->guestHeaders($guest));
        $res->assertOk()->assertJsonCount(1);
        $this->assertSame($guest->id, $res->json('0.guest_id'));
    }

    public function test_guest_cannot_cancel_someone_elses_reservation(): void
    {
        $owner = $this->makeGuest();
        $attacker = $this->makeGuest('attacker@example.com');
        $reservation = $this->makeReservation($owner, $this->makeRoom());

        $this->postJson("/api/public/reservations/{$reservation->id}/cancel", [], $this->guestHeaders($attacker))
            ->assertStatus(404);
        $this->assertSame('Pending', $reservation->fresh()->status);

        $this->postJson("/api/public/reservations/{$reservation->id}/cancel", [], $this->guestHeaders($owner))
            ->assertOk();
        $this->assertSame('Cancelled', $reservation->fresh()->status);
    }

    public function test_guest_cannot_cancel_checked_in_but_admin_can(): void
    {
        $guest = $this->makeGuest();
        $reservation = $this->makeReservation($guest, $this->makeRoom(), 'Checked In', [
            'check_in' => '2026-11-20', 'check_out' => '2026-11-25',
        ]);

        $this->postJson("/api/public/reservations/{$reservation->id}/cancel", [], $this->guestHeaders($guest))
            ->assertStatus(422);

        $this->postJson("/api/public/reservations/{$reservation->id}/cancel", [], $this->adminHeaders($this->makeAdmin()))
            ->assertOk();
        $this->assertSame('Cancelled', $reservation->fresh()->status);
    }

    public function test_confirm_payment_requires_md5_and_verified_payment(): void
    {
        $guest = $this->makeGuest();
        $reservation = $this->makeReservation($guest, $this->makeRoom());
        $headers = $this->guestHeaders($guest);

        $this->postJson("/api/public/reservations/{$reservation->id}/confirm-payment", ['status' => 'Confirmed'], $headers)
            ->assertStatus(422);

        $this->mockBakong('Transaction not found or not paid yet.');
        $this->postJson("/api/public/reservations/{$reservation->id}/confirm-payment", ['md5' => 'abc'], $headers)
            ->assertStatus(422);
        $this->assertSame('Pending', $reservation->fresh()->status);

        $this->mockBakong(null);
        $this->postJson("/api/public/reservations/{$reservation->id}/confirm-payment", ['md5' => 'abc'], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'Confirmed');
        $this->assertSame('abc', $reservation->fresh()->payment_md5);
    }

    public function test_payment_md5_cannot_be_reused(): void
    {
        $guest = $this->makeGuest();
        $this->makeReservation($guest, $this->makeRoom(), 'Confirmed', ['payment_md5' => 'used']);
        $second = $this->makeReservation($guest, $this->makeRoom());

        $this->mockBakong(null);
        $this->postJson("/api/public/reservations/{$second->id}/confirm-payment", ['md5' => 'used'], $this->guestHeaders($guest))
            ->assertStatus(422);
    }

    public function test_guest_cannot_confirm_someone_elses_reservation(): void
    {
        $owner = $this->makeGuest();
        $attacker = $this->makeGuest('attacker@example.com');
        $reservation = $this->makeReservation($owner, $this->makeRoom());

        $this->mockBakong(null);
        $this->postJson("/api/public/reservations/{$reservation->id}/confirm-payment", ['md5' => 'x'], $this->guestHeaders($attacker))
            ->assertStatus(404);
    }

    public function test_auto_status_command_checks_in_and_out(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-21 13:00:00'));
        $guest = $this->makeGuest();
        $roomIn = $this->makeRoom();
        $roomOut = $this->makeRoom(['status' => 'occupied']);
        $toCheckIn = $this->makeReservation($guest, $roomIn, 'Confirmed', ['check_in' => '2026-11-21', 'check_out' => '2026-11-23']);
        $toCheckOut = $this->makeReservation($guest, $roomOut, 'Checked In', ['check_in' => '2026-11-19', 'check_out' => '2026-11-21']);

        $this->artisan('reservations:auto-status')->assertExitCode(0);

        $this->assertSame('Checked In', $toCheckIn->fresh()->status);
        $this->assertSame('occupied', $roomIn->fresh()->status);
        $this->assertSame('Checked Out', $toCheckOut->fresh()->status);
        $this->assertSame('cleaning', $roomOut->fresh()->status);
    }

    // ---------------------------------------------------------------- deletion guards

    public function test_room_and_guest_with_active_reservation_cannot_be_deleted(): void
    {
        $admin = $this->adminHeaders($this->makeAdmin());
        $guest = $this->makeGuest();
        $room = $this->makeRoom();
        $this->makeReservation($guest, $room, 'Confirmed');

        $this->deleteJson("/api/rooms/{$room->id}", [], $admin)->assertStatus(422);
        $this->deleteJson("/api/guests/{$guest->id}", [], $admin)->assertStatus(422);
        $this->assertNotNull($room->fresh());
        $this->assertNotNull($guest->fresh());
    }

    // ---------------------------------------------------------------- rooms

    public function test_room_filters(): void
    {
        $guest = $this->makeGuest();
        $cheap = $this->makeRoom(['price' => 30, 'type' => 'Standard', 'capacity' => 2]);
        $suite = $this->makeRoom(['price' => 200, 'type' => 'Suite', 'capacity' => 4]);
        $this->makeReservation($guest, $suite, 'Confirmed', ['check_in' => '2026-12-10', 'check_out' => '2026-12-12']);

        $ids = fn ($res) => collect($res->json())->pluck('id')->all();

        $this->assertSame([$cheap->id], $ids($this->getJson('/api/public/rooms?max_price=100')));
        $this->assertSame([$suite->id], $ids($this->getJson('/api/public/rooms?capacity=3')));
        $this->assertSame([$suite->id], $ids($this->getJson('/api/public/rooms?type=Suite')));
        $this->assertSame([$cheap->id], $ids($this->getJson('/api/public/rooms?check_in=2026-12-11&check_out=2026-12-13')));
        $this->assertSame([$suite->id, $cheap->id], $ids($this->getJson('/api/public/rooms?sort=price_desc')));
        $this->getJson('/api/public/rooms/types')->assertExactJson(['Standard', 'Suite']);
    }

    public function test_admin_can_save_room_description_and_amenities(): void
    {
        $admin = $this->adminHeaders($this->makeAdmin());

        $res = $this->postJson('/api/rooms', [
            'number' => '301', 'type' => 'Suite', 'floor' => '3', 'capacity' => 2, 'price' => 99,
            'status' => 'available', 'description' => 'Ocean view suite',
            'amenities' => json_encode(['Wi-Fi', 'Sea view', 'Wi-Fi']),
        ], $admin)->assertCreated();

        $this->assertSame(['Wi-Fi', 'Sea view'], $res->json('amenities'));
        $this->assertSame('Ocean view suite', $res->json('description'));
    }

    public function test_lists_paginate_only_when_requested(): void
    {
        $admin = $this->adminHeaders($this->makeAdmin());
        $this->makeGuest('a@example.com');
        $this->makeGuest('b@example.com');
        $this->makeGuest('c@example.com');

        $this->getJson('/api/guests', $admin)->assertOk()->assertJsonCount(3);
        $this->getJson('/api/guests?per_page=2', $admin)
            ->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(2, 'data');
    }

    // ---------------------------------------------------------------- reviews

    public function test_review_only_after_checkout_and_only_own(): void
    {
        $guest = $this->makeGuest();
        $other = $this->makeGuest('other@example.com');
        $room = $this->makeRoom();
        $pending = $this->makeReservation($guest, $room);
        $done = $this->makeReservation($guest, $room, 'Checked Out', ['check_in' => '2026-11-01', 'check_out' => '2026-11-03']);

        $this->postJson("/api/public/reservations/{$pending->id}/review", ['rating' => 5], $this->guestHeaders($guest))
            ->assertStatus(422);
        $this->postJson("/api/public/reservations/{$done->id}/review", ['rating' => 5], $this->guestHeaders($other))
            ->assertStatus(404);
        $this->postJson("/api/public/reservations/{$done->id}/review", ['rating' => 6], $this->guestHeaders($guest))
            ->assertStatus(422);

        $this->postJson("/api/public/reservations/{$done->id}/review", ['rating' => 4, 'comment' => 'Nice'], $this->guestHeaders($guest))
            ->assertCreated();
        // second submit edits instead of duplicating
        $this->postJson("/api/public/reservations/{$done->id}/review", ['rating' => 5], $this->guestHeaders($guest))
            ->assertOk();

        $this->assertSame(1, Review::count());
        $this->getJson("/api/public/rooms/{$room->id}/reviews")->assertOk()->assertJsonPath('0.rating', 5);
        $this->assertEquals(5, (float) $this->getJson('/api/public/rooms')->json('0.reviews_avg_rating'));
    }

    // ---------------------------------------------------------------- profile & password reset

    public function test_guest_can_update_profile_and_change_password(): void
    {
        $guest = $this->makeGuest();
        $headers = $this->guestHeaders($guest);

        $this->putJson('/api/public/guests/me', ['name' => 'Renamed', 'phone' => '099'], $headers)
            ->assertOk()->assertJsonPath('guest.name', 'Renamed');

        $this->putJson('/api/public/guests/me/password', [
            'current_password' => 'wrong', 'password' => 'newpass1', 'password_confirmation' => 'newpass1',
        ], $headers)->assertStatus(422);

        $this->putJson('/api/public/guests/me/password', [
            'current_password' => 'secret123', 'password' => 'newpass1', 'password_confirmation' => 'newpass1',
        ], $headers)->assertOk();

        $this->assertTrue(Hash::check('newpass1', $guest->fresh()->password));
    }

    public function test_guest_forgot_and_reset_password(): void
    {
        $guest = $this->makeGuest();

        $this->postJson('/api/public/guests/forgot-password', ['email' => 'nobody@example.com'])->assertOk();
        $this->postJson('/api/public/guests/forgot-password', ['email' => $guest->email])->assertOk();

        $token = null;
        Notification::assertSentTo($guest, GuestResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;
            return true;
        });

        $this->postJson('/api/public/guests/reset-password', [
            'token' => 'bad-token', 'email' => $guest->email, 'password' => 'brandnew1', 'password_confirmation' => 'brandnew1',
        ])->assertStatus(422);

        $this->postJson('/api/public/guests/reset-password', [
            'token' => $token, 'email' => $guest->email, 'password' => 'brandnew1', 'password_confirmation' => 'brandnew1',
        ])->assertOk();

        $this->assertTrue(Hash::check('brandnew1', $guest->fresh()->password));
    }

    // ---------------------------------------------------------------- audit log & versioning

    public function test_admin_changes_are_written_to_audit_log_without_secrets(): void
    {
        $admin = $this->makeAdmin();
        $headers = $this->adminHeaders($admin);

        $this->postJson('/api/guests', ['name' => 'G', 'email' => 'g@example.com', 'password' => 'secret123'], $headers)
            ->assertCreated();

        $log = ActivityLog::first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('created', $log->action);
        $this->assertSame('guests', $log->subject);
        $this->assertArrayNotHasKey('password', $log->payload ?? []);

        $this->getJson('/api/activity-logs', $headers)->assertOk()->assertJsonPath('total', 1);
    }

    public function test_v1_prefix_serves_same_api(): void
    {
        $this->makeRoom();
        $this->getJson('/api/v1/public/rooms')->assertOk()->assertJsonCount(1);
    }

    // ---------------------------------------------------------------- QR token & RBAC security

    public function test_concierge_room_info_works_and_pos_charge_to_room_requires_qr_token(): void
    {
        $room = $this->makeRoom(['number' => '101']);
        $qrToken = app(\App\Services\RoomQrTokenService::class)->generate('101');

        // Direct concierge room info works (for ServicesPage / QR)
        $this->getJson('/api/public/concierge/room/101')->assertOk();
        $this->getJson("/api/public/concierge/room/101?token={$qrToken}")->assertOk();

        // With active guest stay -> 200
        $guest = $this->makeGuest();
        $this->makeReservation($guest, $room, 'Checked In');
        $this->getJson('/api/public/concierge/room/101', $this->guestHeaders($guest))->assertOk();
    }

    public function test_pos_front_desk_requires_staff_and_in_room_requires_qr_token(): void
    {
        $room = $this->makeRoom(['number' => '202']);
        $catId = \Illuminate\Support\Facades\DB::table('pos_categories')->insertGetId([
            'name' => 'Drinks',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $itemId = \Illuminate\Support\Facades\DB::table('pos_items')->insertGetId([
            'category_id' => $catId,
            'name' => 'Water',
            'price' => 1.50,
            'is_available' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Unauthenticated front_desk_pos -> 401
        $this->postJson('/api/public/pos/orders', [
            'room_number' => '202',
            'order_source' => 'front_desk_pos',
            'items' => [['pos_item_id' => $itemId, 'quantity' => 1]],
        ])->assertStatus(401);

        // Unauthenticated in_room_concierge charged_to_room without QR token -> 403
        $this->postJson('/api/public/pos/orders', [
            'room_number' => '202',
            'order_source' => 'in_room_concierge',
            'payment_status' => 'charged_to_room',
            'items' => [['pos_item_id' => $itemId, 'quantity' => 1]],
        ])->assertStatus(403);

        // Valid QR token -> 201
        $qrToken = app(\App\Services\RoomQrTokenService::class)->generate('202');
        $this->postJson('/api/public/pos/orders', [
            'room_number' => '202',
            'order_source' => 'in_room_concierge',
            'payment_status' => 'charged_to_room',
            'qr_token' => $qrToken,
            'items' => [['pos_item_id' => $itemId, 'quantity' => 1]],
        ])->assertCreated();
    }

    public function test_rbac_blocks_unauthorized_staff_role_from_admin_routes(): void
    {
        $kitchenUser = User::create([
            'name' => 'Chef',
            'email' => 'chef@example.com',
            'password' => Hash::make('secret123'),
        ]);
        $roleId = \Illuminate\Support\Facades\DB::table('roles')->insertGetId([
            'name' => 'Kitchen',
            'code' => 'KITCHEN',
            'description' => 'Kitchen staff',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('user_role')->insert([
            'user_id' => $kitchenUser->id,
            'role_id' => $roleId,
        ]);

        $headers = $this->adminHeaders($kitchenUser);
        $room = $this->makeRoom();

        // Kitchen user cannot delete rooms or read guests
        $this->deleteJson("/api/rooms/{$room->id}", [], $headers)->assertStatus(403);
        $this->getJson('/api/guests', $headers)->assertStatus(403);
        $this->getJson('/api/reservations', $headers)->assertStatus(403);
    }

    public function test_kitchen_pos_menu_and_category_crud(): void
    {
        $headers = $this->adminHeaders($this->makeAdmin());

        $cat = $this->postJson('/api/pos/categories', [
            'name' => 'Desserts',
            'name_km' => 'បង្អែម',
        ], $headers)->assertCreated()->json('category');

        $this->putJson("/api/pos/categories/{$cat['id']}", [
            'name' => 'Sweet Desserts',
        ], $headers)->assertOk();

        $item = $this->postJson('/api/pos/items', [
            'category_id' => $cat['id'],
            'name' => 'Mango Sticky Rice',
            'price' => 4.50,
            'item_type' => 'dining',
            'is_available' => false,
        ], $headers)->assertCreated()->json('item');

        // Admin menu endpoint returns categories and flat items list (including sold-out items)
        $this->getJson('/api/pos/menu?all=1', $headers)
            ->assertOk()
            ->assertJsonStructure(['categories', 'items'])
            ->assertJsonFragment(['name' => 'Mango Sticky Rice']);

        // Cannot delete category while it still has items
        $this->deleteJson("/api/pos/categories/{$cat['id']}", [], $headers)->assertStatus(422);

        // Delete item, then delete empty category
        $this->deleteJson("/api/pos/items/{$item['id']}", [], $headers)->assertOk();
        $this->deleteJson("/api/pos/categories/{$cat['id']}", [], $headers)->assertOk();
    }

    public function test_reservation_reminder_command_sends_pre_arrival_and_checkout_notifications(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-21 08:00:00'));

        $guestArrival = $this->makeGuest('arrival@example.com');
        $guestCheckout = $this->makeGuest('checkout@example.com');
        $room1 = $this->makeRoom();
        $room2 = $this->makeRoom();

        $this->makeReservation($guestArrival, $room1, 'Confirmed', [
            'check_in' => '2026-11-22',
            'check_out' => '2026-11-24',
        ]);
        $this->makeReservation($guestCheckout, $room2, 'Checked In', [
            'check_in' => '2026-11-19',
            'check_out' => '2026-11-21',
        ]);

        $this->artisan('reservations:send-reminders')->assertExitCode(0);

        Notification::assertSentTo($guestArrival, \App\Notifications\ReservationReminderNotification::class, function ($n) {
            return $n->reminderType === 'pre_arrival';
        });
        Notification::assertSentTo($guestCheckout, \App\Notifications\ReservationReminderNotification::class, function ($n) {
            return $n->reminderType === 'checkout';
        });

        // Running again on the same day should not duplicate notifications
        Notification::fake();
        $this->artisan('reservations:send-reminders')->assertExitCode(0);
        Notification::assertNothingSent();
    }

    public function test_concierge_service_catalog_crud(): void
    {
        $headers = $this->adminHeaders($this->makeAdmin());
        $room = $this->makeRoom(['number' => '105']);

        // Auto-seeds 9 defaults
        $this->getJson('/api/concierge-services', $headers)
            ->assertOk()
            ->assertJsonCount(9, 'services');

        // Create
        $svc = $this->postJson('/api/concierge-services', [
            'type' => 'amenities',
            'icon' => 'coffee',
            'title_en' => 'Extra Coffee Pods',
            'title_km' => 'កាហ្វេបន្ថែម',
            'desc_en' => '2 Nespresso pods',
            'is_active' => true,
        ], $headers)->assertCreated()->json('service');

        // Update
        $this->putJson("/api/concierge-services/{$svc['id']}", [
            'type' => 'amenities',
            'title_en' => 'Extra Espresso Pods',
        ], $headers)->assertOk()->assertJsonPath('service.title_en', 'Extra Espresso Pods');

        // Public concierge returns active services
        $this->getJson('/api/public/concierge/room/105')
            ->assertOk()
            ->assertJsonFragment(['title_en' => 'Extra Espresso Pods']);

        // Delete
        $this->deleteJson("/api/concierge-services/{$svc['id']}", [], $headers)->assertOk();
    }

    public function test_addon_service_catalog_crud(): void
    {
        $headers = $this->adminHeaders($this->makeAdmin());

        // Auto-seeds 4 defaults
        $this->getJson('/api/addon-services', $headers)
            ->assertOk()
            ->assertJsonCount(4, 'addons');

        // Create
        $addon = $this->postJson('/api/addon-services', [
            'icon' => 'spa',
            'name_en' => 'Khmer Herbal Spa',
            'name_km' => 'ស្ប៉ាបុរាណខ្មែរ',
            'desc_en' => '60-minute traditional aromatherapy',
            'price' => 25.00,
            'per_night' => false,
            'is_active' => true,
        ], $headers)->assertCreated()->json('addon');

        // Update
        $this->putJson("/api/addon-services/{$addon['id']}", [
            'name_en' => 'Royal Khmer Spa',
            'price' => 30.00,
        ], $headers)->assertOk()->assertJsonPath('addon.name_en', 'Royal Khmer Spa');

        // Public endpoint returns active add-ons
        $this->getJson('/api/public/addon-services')
            ->assertOk()
            ->assertJsonFragment(['name_en' => 'Royal Khmer Spa']);

        // Delete
        $this->deleteJson("/api/addon-services/{$addon['id']}", [], $headers)->assertOk();
    }

    public function test_unpaid_pos_orders_and_mark_paid_at_checkout(): void
    {
        $headers = $this->adminHeaders($this->makeAdmin());
        $guest = $this->makeGuest();
        $room = $this->makeRoom(['number' => '202']);
        $res = \App\Models\Reservations::create([
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'check_in' => now()->toDateString(),
            'check_out' => now()->addDay()->toDateString(),
            'status' => 'Checked In',
            'total' => 50.00,
        ]);

        \App\Models\PosOrder::create([
            'order_number' => 'POS-TEST-001',
            'reservation_id' => $res->id,
            'guest_id' => $guest->id,
            'room_number' => '202',
            'guest_name' => $guest->name,
            'order_source' => 'front_desk',
            'status' => 'delivered',
            'payment_status' => 'charged_to_room',
            'subtotal' => 12.00,
            'tax' => 0,
            'total' => 12.00,
        ]);

        $this->getJson("/api/reservations/{$res->id}/unpaid-pos", $headers)
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('unpaid_total', 12);

        $this->postJson("/api/reservations/{$res->id}/mark-pos-paid", [
            'payment_status' => 'paid_cash',
        ], $headers)->assertOk()->assertJsonPath('updated_count', 1);

        $this->getJson("/api/reservations/{$res->id}/unpaid-pos", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'orders');
    }

    public function test_deposit_50_payment_option_validates_half_amount(): void
    {
        $guest = $this->makeGuest();
        $room = $this->makeRoom(['number' => '305', 'price' => 100.00]);
        $headers = $this->guestHeaders($guest);

        $res = $this->postJson('/api/public/reservations', [
            'room_id' => $room->id,
            'check_in' => now()->addDays(3)->toDateString(),
            'check_out' => now()->addDays(4)->toDateString(),
            'payment_option' => 'deposit_50',
        ], $headers)->assertCreated()->json();

        $this->assertEquals(100.00, (float) $res['total']);
        $this->assertEquals(50.00, (float) $res['payable_amount']);
        $this->assertEquals('deposit_50', $res['payment_option']);

        $md5 = md5('bakong-deposit-50-tx');
        $bakong = \Mockery::mock(\App\Services\BakongPaymentService::class);
        $bakong->shouldReceive('validatePaymentFor')
            ->once()
            ->with($md5, 50.00)
            ->andReturn(null);
        $this->app->instance(\App\Services\BakongPaymentService::class, $bakong);

        $this->postJson("/api/public/reservations/{$res['id']}/confirm-payment", [
            'md5' => $md5,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'Confirmed')
            ->assertJsonPath('paid_amount', 50);
    }

    public function test_room_ical_export_and_blocked_overlap(): void
    {
        $headers = $this->adminHeaders($this->makeAdmin());
        $guest = $this->makeGuest();
        $room = $this->makeRoom(['number' => '401', 'price' => 80.00]);

        \App\Models\Reservations::create([
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'check_in' => now()->addDays(2)->toDateString(),
            'check_out' => now()->addDays(4)->toDateString(),
            'status' => 'Confirmed',
            'total' => 160.00,
        ]);

        $settings = $this->getJson("/api/rooms/{$room->id}/ical-settings", $headers)
            ->assertOk()
            ->json();

        $this->assertNotEmpty($settings['ical_feed_url']);
        $room->refresh();

        $icsResp = $this->get("/api/public/rooms/{$room->id}/ical/{$room->ical_token}.ics")
            ->assertOk();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $icsResp->getContent());
        $this->assertStringContainsString('BEGIN:VEVENT', $icsResp->getContent());

        // External iCal block prevents double booking
        \App\Models\RoomBlockedDate::create([
            'room_id' => $room->id,
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(12)->toDateString(),
            'source' => 'ical',
            'summary' => 'Booking.com Reservation',
        ]);

        $this->postJson('/api/public/reservations', [
            'room_id' => $room->id,
            'check_in' => now()->addDays(10)->toDateString(),
            'check_out' => now()->addDays(11)->toDateString(),
        ], $this->guestHeaders($guest))->assertStatus(422);
    }

    public function test_post_checkout_review_request_is_sent_once(): void
    {
        Notification::fake();
        $headers = $this->adminHeaders($this->makeAdmin());
        $guest = $this->makeGuest('reviewguest@example.com');
        $room = $this->makeRoom(['number' => '402']);

        $res = \App\Models\Reservations::create([
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'check_in' => now()->subDays(2)->toDateString(),
            'check_out' => now()->toDateString(),
            'status' => 'Checked In',
            'total' => 120.00,
        ]);

        $this->postJson("/api/reservations/{$res->id}/quick-status", [
            'status' => 'Checked Out',
        ], $headers)->assertOk();

        Notification::assertSentTo($guest, \App\Notifications\ReservationReminderNotification::class, function ($n) {
            return $n->reminderType === 'review_request';
        });

        // Running reminders command afterwards should not send a duplicate review request
        Notification::fake();
        $this->artisan('reservations:send-reminders')->assertExitCode(0);
        Notification::assertNotSentTo($guest, \App\Notifications\ReservationReminderNotification::class, function ($n) {
            return $n->reminderType === 'review_request';
        });
    }

    public function test_admin_can_collect_remaining_deposit_balance(): void
    {
        $headers = $this->adminHeaders($this->makeAdmin());
        $guest = $this->makeGuest();
        $room = $this->makeRoom(['number' => '405', 'price' => 100.00]);

        $res = \App\Models\Reservations::create([
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'check_in' => now()->toDateString(),
            'check_out' => now()->addDay()->toDateString(),
            'status' => 'Checked In',
            'total' => 100.00,
            'payment_option' => 'deposit_50',
            'deposit_amount' => 50.00,
            'paid_amount' => 50.00,
        ]);

        $this->postJson("/api/reservations/{$res->id}/collect-balance", [
            'payment_method' => 'Cash',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('collected_amount', 50)
            ->assertJsonPath('reservation.paid_amount', 100);
    }

    public function test_ical_sync_all_command_updates_blocked_dates(): void
    {
        $room = $this->makeRoom([
            'number' => '406',
        ]);
        $room->update(['ical_import_url' => 'https://example.com/room-406.ics']);

        $start = now()->addDays(5)->format('Ymd');
        $end = now()->addDays(7)->format('Ymd');
        $icsBody = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:ext-1\r\nDTSTART;VALUE=DATE:{$start}\r\nDTEND;VALUE=DATE:{$end}\r\nSUMMARY:Agoda Booking\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        \Illuminate\Support\Facades\Http::fake([
            'https://example.com/room-406.ics' => \Illuminate\Support\Facades\Http::response($icsBody, 200),
        ]);

        $this->artisan('ical:sync-all')->assertExitCode(0);

        $this->assertSame(1, \App\Models\RoomBlockedDate::where('room_id', $room->id)->count());
        $this->assertNotNull($room->fresh()->ical_last_synced_at);
    }

    public function test_auto_status_marks_past_confirmed_as_no_show(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-05 09:00:00'));
        $guest = $this->makeGuest();
        $room = $this->makeRoom(['number' => '407', 'status' => 'available']);

        $missed = $this->makeReservation($guest, $room, 'Confirmed', [
            'check_in' => '2026-12-03',
            'check_out' => '2026-12-06',
        ]);

        $this->artisan('reservations:auto-status')->assertExitCode(0);

        $this->assertSame('No Show', $missed->fresh()->status);
        $this->assertSame('available', $room->fresh()->status);
    }

    public function test_guest_can_complete_online_pre_checkin(): void
    {
        $guest = $this->makeGuest('precheckin@example.com');
        $room = $this->makeRoom(['number' => '408']);
        $res = $this->makeReservation($guest, $room, 'Confirmed', [
            'check_in' => now()->addDay()->toDateString(),
            'check_out' => now()->addDays(2)->toDateString(),
        ]);

        $this->postJson("/api/public/reservations/{$res->id}/pre-checkin", [
            'verify_contact' => 'precheckin@example.com',
            'id_card_type' => 'Passport',
            'id_card_number' => 'N9988776',
            'nationality' => 'Cambodian',
            'arrival_time' => '14:00',
            'guest_signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        ])
            ->assertOk()
            ->assertJsonPath('reservation.arrival_time', '14:00');

        $this->assertNotNull($res->fresh()->pre_checked_in_at);
        $this->assertSame('N9988776', $guest->fresh()->id_card_number);
    }

    public function test_admin_can_save_room_khmer_fields(): void
    {
        $headers = $this->adminHeaders($this->makeAdmin());
        $room = $this->makeRoom(['number' => '409']);

        $this->putJson("/api/rooms/{$room->id}", [
            'number' => $room->number,
            'type' => $room->type,
            'floor' => $room->floor,
            'capacity' => $room->capacity,
            'price' => $room->price,
            'type_km' => 'បន្ទប់ប្រណិត',
            'description_km' => 'បន្ទប់ធំទូលាយមានវេរ៉ង់ដា',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('type_km', 'បន្ទប់ប្រណិត')
            ->assertJsonPath('description_km', 'បន្ទប់ធំទូលាយមានវេរ៉ង់ដា');
    }

    public function test_guest_can_toggle_and_list_wishlist_rooms(): void
    {
        $guest = $this->makeGuest('wishlist@example.com');
        $room = $this->makeRoom(['number' => '410']);

        $this->getJson('/api/public/wishlist')->assertStatus(401);

        $headers = $this->guestHeaders($guest);

        $this->postJson('/api/public/wishlist/toggle', ['room_id' => $room->id], $headers)
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('room_ids.0', $room->id);

        $this->getJson('/api/public/wishlist', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'room_ids')
            ->assertJsonPath('rooms.0.id', $room->id);

        $this->postJson('/api/public/wishlist/toggle', ['room_id' => $room->id], $headers)
            ->assertOk()
            ->assertJsonPath('saved', false)
            ->assertJsonCount(0, 'room_ids');
    }
}
