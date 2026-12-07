<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Services\S3Service;
use Illuminate\Support\Facades\Auth;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\JWT;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use App\Notifications\AdminResetPasswordNotification;
use App\Notifications\AdminOtpResetPasswordNotification;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name' => "required|string",
            'email' => "required|string|email|unique:users,email",
            'password' => "required|string|min:6|confirmed",
            'phone' => "nullable|string",
            'address' => "nullable|string",
            'image' => "nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048",
            'type' => "nullable|string",
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => bcrypt($request->password),
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $s3 = app(S3Service::class);
            $uploadResult = $s3->uploadImage($request->file('image')->getRealPath(), 'profiles');
            $imagePath = $uploadResult['url'] ?? null;
        }

        $user->profile()->create([
            'phone' => $request->phone,
            'address' => $request->address,
            'image' => $imagePath,
            'type' => $request->type,
        ]);

        return response()->json(['message' => 'User registered successfully', 'user' => $user->load('profile')], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string|min:6',
        ]);

        try {
            if (! $token = JWTAuth::attempt($request->only('email', 'password'))) {
                return response()->json(['error' => 'Invalid credentials'], 401);
            }
        } catch (JWTException $e) {
            return response()->json(['error' => 'Could not create token'], 500);
        }

        $user = Auth::user();

        // 2-Step Verification Check
        if ($user->two_factor_enabled) {
            try {
                JWTAuth::invalidate($token);
            } catch (\Exception $e) {}

            $otp = sprintf('%06d', random_int(100000, 999999));
            $user->two_factor_code = $otp;
            $user->two_factor_expires_at = Carbon::now()->addMinutes(10);
            $user->save();

            try {
                $user->notify(new \App\Notifications\TwoFactorOtpNotification($otp));
            } catch (\Exception $e) {
                // Email send failure logged
            }

            $tempToken = encrypt([
                'user_id' => $user->id,
                'email' => $user->email,
                'created_at' => time(),
            ]);

            return response()->json([
                'two_factor_required' => true,
                'email' => $user->email,
                'temp_token' => $tempToken,
                'message' => 'Please enter the 6-digit verification code sent to your email.'
            ]);
        }
        
        $roleIds = DB::select("
            SELECT r.*
            FROM roles r
            INNER JOIN user_role ur ON r.id = ur.role_id
            WHERE ur.user_id = ?
        ", [JWTAuth::user()->id]);
        
        $permissions = DB::select("
            SELECT p.*
            FROM permissions p
            INNER JOIN permission_roles pr ON p.id = pr.permission_id
            INNER JOIN roles r ON pr.role_id = r.id
            INNER JOIN user_role ur ON r.id = ur.role_id
            WHERE ur.user_id = ?
        ", [JWTAuth::user()->id]);
        return response()->json(['token' => $token, 'user' => Auth::user()->load('profile'), 'permissions'=> $permissions, 'roles' => $roleIds]);
    }

    public function logout(Request $request)
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());
            return response()->json(['message' => 'User logged out successfully']);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Could not log out user'], 500);
        }
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $user = User::where('email', $request->email)->first();

        // Always return generic success message to prevent user enumeration
        if (! $user) {
            return response()->json([
                'message' => 'If an account exists for that email, a 6-digit OTP code has been sent.',
                'email' => $request->email,
            ]);
        }

        // Generate 6-digit numeric OTP
        $otp = sprintf('%06d', random_int(100000, 999999));

        DB::table('password_resets')->updateOrInsert(
            ['email' => $user->email],
            [
                'token' => $otp,
                'created_at' => now(),
            ]
        );

        try {
            $user->notify(new AdminOtpResetPasswordNotification($otp));
        } catch (\Throwable $e) {
            \Log::error('Admin OTP reset password email failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to send email via SMTP: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'message' => 'A 6-digit OTP code has been sent to your email.',
            'email' => $user->email,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = User::where('email', $request->email)->first();
        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        // Check if OTP was provided
        if ($request->filled('otp')) {
            $record = DB::table('password_resets')
                ->where('email', $request->email)
                ->where('token', $request->otp)
                ->first();

            if (! $record) {
                return response()->json(['message' => 'Invalid OTP code. Please check and try again.'], 422);
            }

            if (Carbon::parse($record->created_at)->addMinutes(10)->isPast()) {
                return response()->json(['message' => 'OTP code has expired. Please request a new one.'], 422);
            }

            $user->forceFill(['password' => Hash::make($request->password)])->save();
            DB::table('password_resets')->where('email', $request->email)->delete();

            return response()->json([
                'message' => 'Password has been reset successfully. You can now log in.',
            ]);
        }

        // Fallback to token if provided
        if ($request->filled('token')) {
            $status = Password::broker('users')->reset(
                $request->only('email', 'password', 'password_confirmation', 'token'),
                function (User $user, string $password) {
                    $user->forceFill(['password' => Hash::make($password)])->save();
                }
            );

            if ($status !== Password::PASSWORD_RESET) {
                return response()->json(['message' => __($status)], 422);
            }

            return response()->json([
                'message' => 'Password has been reset successfully. You can now log in.',
            ]);
        }

        return response()->json(['message' => 'OTP code is required.'], 422);
    }

    public function verifyTwoFactor(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string',
            'temp_token' => 'required|string',
        ]);

        try {
            $payload = decrypt($request->temp_token);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Invalid or expired session. Please login again.'], 401);
        }

        if (empty($payload['user_id']) || $payload['email'] !== $request->email) {
            return response()->json(['error' => 'Invalid session data. Please login again.'], 401);
        }

        $user = User::find($payload['user_id']);
        if (!$user || !$user->two_factor_enabled) {
            return response()->json(['error' => 'User not found or 2-Step Verification not enabled.'], 404);
        }

        if (!$user->two_factor_code || $user->two_factor_code !== trim($request->otp)) {
            return response()->json(['error' => 'The verification code entered is incorrect.'], 422);
        }

        if (!$user->two_factor_expires_at || Carbon::parse($user->two_factor_expires_at)->isPast()) {
            return response()->json(['error' => 'The verification code has expired. Please request a new one.'], 422);
        }

        // Clear 2FA code
        $user->two_factor_code = null;
        $user->two_factor_expires_at = null;
        $user->save();

        // Generate JWT token
        $token = JWTAuth::fromUser($user);

        $roleIds = DB::select("
            SELECT r.*
            FROM roles r
            INNER JOIN user_role ur ON r.id = ur.role_id
            WHERE ur.user_id = ?
        ", [$user->id]);

        $permissions = DB::select("
            SELECT p.*
            FROM permissions p
            INNER JOIN permission_roles pr ON p.id = pr.permission_id
            INNER JOIN roles r ON pr.role_id = r.id
            INNER JOIN user_role ur ON r.id = ur.role_id
            WHERE ur.user_id = ?
        ", [$user->id]);

        return response()->json([
            'token' => $token,
            'user' => $user->load('profile'),
            'permissions' => $permissions,
            'roles' => $roleIds
        ]);
    }

    public function resendTwoFactor(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'temp_token' => 'required|string',
        ]);

        try {
            $payload = decrypt($request->temp_token);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Invalid or expired session. Please login again.'], 401);
        }

        $user = User::find($payload['user_id']);
        if (!$user || $user->email !== $request->email) {
            return response()->json(['error' => 'User not found.'], 404);
        }

        $otp = sprintf('%06d', random_int(100000, 999999));
        $user->two_factor_code = $otp;
        $user->two_factor_expires_at = Carbon::now()->addMinutes(10);
        $user->save();

        try {
            $user->notify(new \App\Notifications\TwoFactorOtpNotification($otp));
        } catch (\Throwable $e) {
            \Log::error('Resend 2FA OTP failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'A new 6-digit verification code has been sent to your email.',
        ]);
    }
}