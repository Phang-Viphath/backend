<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithList;
use Illuminate\Http\Request;
use App\Models\Guests;
use App\Services\S3Service;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Notifications\GuestResetPasswordNotification;

class GuestsController extends Controller
{
    use RespondsWithList;

    /**
     * Admin list. Optional: ?search= (name/email/phone), ?per_page=
     */
    public function index(Request $request)
    {
        $query = Guests::query()->orderByDesc('id');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('id_card_number', 'like', "%{$search}%")
                    ->orWhere('loyalty_tier', 'like', "%{$search}%")
                    ->orWhere('nationality', 'like', "%{$search}%");
            });
        }

        if ($tier = trim((string) $request->query('tier', ''))) {
            $query->where('loyalty_tier', $tier);
        }

        return $this->respondList($request, $query);
    }

    // ---------- Client website: guest's own profile ----------

    public function updateMe(Request $request)
    {
        /** @var Guests $guest */
        $guest = auth('guest')->user();

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'phone' => 'nullable|string|max:30',
            'email' => 'sometimes|required|email|unique:guests,email,' . $guest->id,
        ]);

        $guest->update($validated);

        return response()->json(['message' => 'Profile updated successfully', 'guest' => $guest->fresh()]);
    }

    public function uploadMyImage(Request $request)
    {
        /** @var Guests $guest */
        $guest = auth('guest')->user();

        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $s3 = app(S3Service::class);
        if ($guest->image && !str_starts_with($guest->image, 'https://lh3.googleusercontent.com')) {
            try {
                $s3->deleteImage($guest->image);
            } catch (\Throwable $e) {
                // old image missing — ignore
            }
        }
        $upload = $s3->uploadImage($request->file('image')->getRealPath(), 'guests');
        $guest->update(['image' => $upload['url']]);

        return response()->json(['message' => 'Profile image updated', 'guest' => $guest->fresh()]);
    }

    public function changeMyPassword(Request $request)
    {
        /** @var Guests $guest */
        $guest = auth('guest')->user();

        $request->validate([
            // Google-only accounts never chose a password, so current_password is optional for them.
            'current_password' => $guest->google_id ? 'nullable|string' : 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if (!$guest->google_id && !Hash::check($request->current_password, $guest->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $guest->update(['password' => Hash::make($request->password)]);

        return response()->json(['message' => 'Password changed successfully']);
    }

    // ---------- Client website: forgot / reset password ----------

    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $guest = Guests::where('email', $request->email)->first();

        // Always return generic success message to prevent user enumeration
        if (! $guest) {
            return response()->json([
                'message' => 'If an account exists for that email, a 6-digit OTP code has been sent.',
                'email' => $request->email,
            ]);
        }

        // Generate 6-digit numeric OTP
        $otp = sprintf('%06d', random_int(100000, 999999));

        DB::table('guest_password_resets')->updateOrInsert(
            ['email' => $guest->email],
            [
                'token' => $otp,
                'created_at' => now(),
            ]
        );

        try {
            $guest->notify(new GuestResetPasswordNotification($otp));
        } catch (\Throwable $e) {
            \Log::error('Guest OTP reset password email failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to send email via SMTP: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'message' => 'A 6-digit OTP code has been sent to your email.',
            'email' => $guest->email,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $guest = Guests::where('email', $request->email)->first();
        if (! $guest) {
            return response()->json(['message' => 'Guest account not found.'], 404);
        }

        // Check if OTP was provided
        $code = $request->input('otp', $request->input('token'));
        if ($code) {
            $record = DB::table('guest_password_resets')
                ->where('email', $request->email)
                ->where('token', $code)
                ->first();

            if ($record) {
                if (Carbon::parse($record->created_at)->addMinutes(10)->isPast()) {
                    return response()->json(['message' => 'OTP code has expired. Please request a new one.'], 422);
                }

                $guest->forceFill(['password' => Hash::make($request->password)])->save();
                DB::table('guest_password_resets')->where('email', $request->email)->delete();

                return response()->json([
                    'message' => 'Password has been reset successfully. You can now log in.',
                ]);
            }
        }

        // Fallback to broker token if provided
        if ($request->filled('token')) {
            $status = Password::broker('guests')->reset(
                $request->only('email', 'password', 'password_confirmation', 'token'),
                function (Guests $guest, string $password) {
                    $guest->forceFill(['password' => Hash::make($password)])->save();
                }
            );

            if ($status !== Password::PASSWORD_RESET) {
                return response()->json(['message' => __($status)], 422);
            }

            return response()->json(['message' => 'Password has been reset successfully. You can now log in.']);
        }

        return response()->json(['message' => 'Invalid or expired OTP code. Please check and try again.'], 422);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'email' => 'required|string|email|unique:guests,email',
            'password' => 'required|string|min:6',
            'phone' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'id_card_type' => 'nullable|string|max:50',
            'id_card_number' => 'nullable|string|max:100',
            'nationality' => 'nullable|string|max:100',
            'gender' => 'nullable|string|max:20',
            'dob' => 'nullable|date',
            'address' => 'nullable|string|max:1000',
            'id_card_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:4096',
        ]);

        $imageUrl = null;
        if ($request->hasFile('image')) {
            $s3 = app(S3Service::class);
            $upload = $s3->uploadImage($request->file('image')->getRealPath(), 'guests');
            $imageUrl = $upload['url'];
        }

        $idCardImageUrl = null;
        if ($request->hasFile('id_card_image')) {
            $s3 = app(S3Service::class);
            $upload = $s3->uploadImage($request->file('id_card_image')->getRealPath(), 'guests/kyc');
            $idCardImageUrl = $upload['url'];
        }

        $user = auth('api')->user();
        $isVerified = $request->boolean('verify_now', false);

        $guest = Guests::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone' => $request->phone,
            'image' => $imageUrl,
            'id_card_type' => $request->input('id_card_type', 'National ID'),
            'id_card_number' => $request->id_card_number,
            'nationality' => $request->input('nationality', 'Cambodian'),
            'gender' => $request->gender,
            'dob' => $request->dob,
            'address' => $request->address,
            'id_card_image' => $idCardImageUrl,
            'id_verified_at' => $isVerified ? now() : null,
            'id_verified_by' => $isVerified ? ($user?->name ?? 'Front Desk Staff') : null,
        ]);

        $response = ['message' => 'Guest created successfully', 'guest' => $guest];

        // Self sign-up from the client website: log the new guest in.
        if ($request->is('api/public/*', 'api/v1/public/*')) {
            $response['token'] = auth('guest')->login($guest);
            $response['token_type'] = 'bearer';
        }

        return response()->json($response, 201);
    }

    public function show($id)
    {
        $guest = Guests::with([
            'reservations' => function ($q) {
                $q->with('room:id,number,type,price')->orderByDesc('id');
            },
            'reviews' => function ($q) {
                $q->with('room:id,number,type')->orderByDesc('id');
            }
        ])->find($id);

        if (!$guest) {
            return response()->json(['message' => 'Guest not found'], 404);
        }

        $totalSpent = (float) $guest->reservations->where('status', '!=', 'Cancelled')->sum('total');
        $totalBookings = $guest->reservations->count();
        $completedBookings = $guest->reservations->where('status', 'Checked Out')->count();
        $cancelledBookings = $guest->reservations->where('status', 'Cancelled')->count();
        $activeBookings = $guest->reservations->whereIn('status', ['Confirmed', 'Checked In'])->count();
        $isVip = $totalSpent >= 100 || $totalBookings >= 3;

        return response()->json([
            'guest' => $guest,
            'stats' => [
                'total_spent' => round($totalSpent, 2),
                'total_bookings' => $totalBookings,
                'completed_bookings' => $completedBookings,
                'cancelled_bookings' => $cancelledBookings,
                'active_bookings' => $activeBookings,
                'is_vip' => $isVip,
                'tier' => $isVip ? 'VIP' : 'Regular'
            ]
        ]);
    }

    public function loginByEmail(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string'
        ]);

        $guest = Guests::where('email', $validated['email'])->first();
        if (!$guest) {
            return response()->json(['message' => 'Guest not found'], 404);
        }
        if (!Hash::check($validated['password'], $guest->password)) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        return response()->json([
            'message' => 'Login successful',
            'guest' => $guest,
            'token' => auth('guest')->login($guest),
            'token_type' => 'bearer',
        ]);
    }

    /**
     * Currently authenticated guest (client website) with full loyalty summary.
     */
    public function me()
    {
        /** @var Guests|null $guest */
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $loyalty = app(\App\Services\LoyaltyService::class)->getGuestLoyaltySummary($guest);
        $data = $guest->toArray();
        $data['loyalty'] = $loyalty;
        $data['loyalty_tier'] = $loyalty['tier'];
        $data['loyalty_discount'] = $loyalty['discount_percent'];
        $data['loyalty_points'] = $loyalty['points'];
        $data['lifetime_spent'] = $loyalty['lifetime_spent'];
        $data['is_vip'] = $loyalty['is_vip'];

        return response()->json($data);
    }

    /**
     * Client website: full loyalty tier details, perks and progress.
     */
    public function myLoyalty()
    {
        /** @var Guests|null $guest */
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $summary = app(\App\Services\LoyaltyService::class)->getGuestLoyaltySummary($guest);
        return response()->json($summary);
    }

    /**
     * Admin Panel: guest loyalty profile and lifetime breakdown.
     */
    public function guestLoyalty($id)
    {
        $guest = Guests::findOrFail($id);
        $summary = app(\App\Services\LoyaltyService::class)->getGuestLoyaltySummary($guest);
        return response()->json($summary);
    }

    public function logoutGuest()
    {
        try {
            auth('guest')->logout();
        } catch (\Throwable $e) {
            // token already invalid/expired
        }
        return response()->json(['message' => 'Logged out']);
    }

    public function update(Request $request, $id)
    {
        $guest = Guests::find($id);
        if (!$guest) {
            return response()->json(['message' => 'Guest not found'], 404);
        }

        $request->validate([
            'name' => 'sometimes|required|string',
            'email' => 'sometimes|required|string|email|unique:guests,email,' . $id,
            'phone' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'id_card_type' => 'nullable|string|max:50',
            'id_card_number' => 'nullable|string|max:100',
            'nationality' => 'nullable|string|max:100',
            'gender' => 'nullable|string|max:20',
            'dob' => 'nullable|date',
            'address' => 'nullable|string|max:1000',
            'id_card_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:4096',
        ]);

        if ($request->hasFile('image')) {
            $s3 = app(S3Service::class);
            if ($guest->image && !str_starts_with($guest->image, 'http')) {
                $s3->deleteImage($guest->image);
            }
            $upload = $s3->uploadImage($request->file('image')->getRealPath(), 'guests');
            $guest->image = $upload['url'];
        }

        if ($request->hasFile('id_card_image')) {
            $s3 = app(S3Service::class);
            if ($guest->id_card_image && !str_starts_with($guest->id_card_image, 'http')) {
                try {
                    $s3->deleteImage($guest->id_card_image);
                } catch (\Throwable $e) {}
            }
            $upload = $s3->uploadImage($request->file('id_card_image')->getRealPath(), 'guests/kyc');
            $guest->id_card_image = $upload['url'];
        }

        $user = auth('api')->user();
        if ($request->boolean('verify_now', false)) {
            $guest->id_verified_at = now();
            $guest->id_verified_by = $user?->name ?? 'Front Desk Staff';
        }

        $guest->fill($request->only([
            'name',
            'email',
            'phone',
            'id_card_type',
            'id_card_number',
            'nationality',
            'gender',
            'dob',
            'address',
        ]));

        $guest->save();

        return response()->json(['message' => 'Guest updated successfully', 'guest' => $guest->fresh()]);
    }

    public function verifyKyc(Request $request, $id)
    {
        $guest = Guests::findOrFail($id);
        $user = auth('api')->user();

        $guest->update([
            'id_verified_at' => now(),
            'id_verified_by' => $user?->name ?? 'Front Desk Staff',
        ]);

        return response()->json([
            'message' => 'Guest identity verified successfully',
            'guest' => $guest->fresh(),
        ]);
    }

    public function registrationCard($id)
    {
        $guest = Guests::with([
            'reservations' => function ($q) {
                $q->with('room')->latest('id');
            }
        ])->findOrFail($id);

        $activeReservation = $guest->reservations->first(function ($r) {
            return in_array($r->status, ['Checked In', 'Confirmed']);
        }) ?? $guest->reservations->first();

        return response()->json([
            'guest' => $guest,
            'reservation' => $activeReservation,
            'hotel_info' => [
                'name' => 'Battambang Hotel',
                'address' => 'Street 2.5, Battambang, Cambodia',
                'phone' => '+855 53 952 000',
                'email' => 'reservation@battambanghotel.com',
                'check_in_time' => '14:00',
                'check_out_time' => '12:00',
            ]
        ]);
    }

    public function destroy($id)
    {
        $guest = Guests::find($id);
        if (!$guest) {
            return response()->json(['message' => 'Guest not found'], 404);
        }

        $hasActive = $guest->reservations()
            ->whereIn('status', ['Pending', 'Confirmed', 'Checked In'])
            ->exists();
        if ($hasActive) {
            return response()->json([
                'message' => 'Cannot delete a guest who has active reservations (Pending, Confirmed or Checked In). Cancel or complete them first.',
            ], 422);
        }

        if ($guest->image) {
            $s3 = app(S3Service::class);
            $s3->deleteImage($guest->image);
        }

        $guest->delete();

        return response()->json(['message' => 'Guest deleted successfully']);
    }
}
