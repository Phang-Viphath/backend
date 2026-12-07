<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use App\Models\User;
use App\Models\Guests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    /**
     * Download and cache Google profile avatar to S3/local storage once on login
     * to prevent client-side lh3.googleusercontent.com 429 rate-limit errors.
     */
    private function cacheGoogleAvatar(?string $avatarUrl): ?string
    {
        if (empty($avatarUrl)) {
            return null;
        }
        if (!str_contains($avatarUrl, 'googleusercontent.com')) {
            return $avatarUrl;
        }

        try {
            $resp = Http::timeout(6)->get($avatarUrl);
            if (!$resp->successful() || empty($resp->body())) {
                return $avatarUrl;
            }

            $tmpPath = tempnam(sys_get_temp_dir(), 'gavatar_');
            if ($tmpPath !== false) {
                file_put_contents($tmpPath, $resp->body());
                try {
                    $s3 = app(\App\Services\S3Service::class);
                    $upload = $s3->uploadImage($tmpPath, 'avatars');
                    if (!empty($upload['url'])) {
                        @unlink($tmpPath);
                        return $upload['url'];
                    }
                } catch (\Throwable $e) {
                    Log::warning('Google avatar S3 cache failed, trying local storage: ' . $e->getMessage());
                }
                @unlink($tmpPath);
            }

            $filename = 'avatars/google_' . Str::random(24) . '.jpg';
            Storage::disk('public')->put($filename, $resp->body());
            return asset('storage/' . $filename);
        } catch (\Throwable $e) {
            Log::warning('Failed to cache Google avatar: ' . $e->getMessage());
            return $avatarUrl;
        }
    }
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();

            $user = User::where('google_id', $googleUser->id)->first();

            if (!$user) {
                $user = User::create([
                    'name' => $googleUser->name,
                    'email' => $googleUser->email,
                    'google_id' => $googleUser->id,
                    'avatar' => $googleUser->avatar,
                    'password' => bcrypt(\Illuminate\Support\Str::random(40)),
                ]);
            }

            Auth::login($user);

            return redirect('/dashboard');
        } catch (\Exception $e) {
            return redirect('/login')->with('error', 'Google authentication failed');
        }
    }

    public function guestRedirect()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    public function guestCallback(Request $request)
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();

            $guest = Guests::where('google_id', $googleUser->id)->first();

            if (!$guest) {
                $guest = Guests::create([
                    'name' => $googleUser->name,
                    'email' => $googleUser->email,
                    'google_id' => $googleUser->id,
                    'image' => $this->cacheGoogleAvatar($googleUser->avatar),
                    'password' => bcrypt(\Illuminate\Support\Str::random(40)),
                ]);
            } elseif (empty($guest->image) || str_contains((string) $guest->image, 'googleusercontent.com')) {
                $cached = $this->cacheGoogleAvatar($googleUser->avatar ?: $guest->image);
                if ($cached && $cached !== $guest->image) {
                    $guest->image = $cached;
                    $guest->saveQuietly();
                }
            }

            $token = auth('guest')->login($guest);

            $frontendUrl = config('services.google.frontend_url');
            // Token is passed in the URL fragment (#) so it is not sent to servers or logged.
            return redirect($frontendUrl . '/auth/google/callback?guest_id=' . $guest->id . '&name=' . urlencode($guest->name) . '&email=' . urlencode($guest->email) . '&image=' . urlencode($guest->image ?? '') . '#token=' . urlencode($token));
        } catch (\Exception $e) {
            \Log::error('Google Auth Failed: ' . $e->getMessage());
            $frontendUrl = config('services.google.frontend_url');
            return redirect($frontendUrl . '/login?error=google_auth_failed');
        }
    }

    /**
     * Serve and cache Google profile avatars locally to prevent browser 429 rate-limit errors.
     * Strictly restricted to *.googleusercontent.com hosts.
     */
    public function proxyAvatar(Request $request)
    {
        $url = trim((string) $request->query('url', ''));
        $parsed = parse_url($url);
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if (
            !$url ||
            ($parsed['scheme'] ?? '') !== 'https' ||
            !($host === 'googleusercontent.com' || str_ends_with($host, '.googleusercontent.com'))
        ) {
            return response()->json(['message' => 'Invalid avatar URL.'], 400);
        }

        $cacheRelPath = 'avatars/proxy_' . md5($url) . '.jpg';
        if (Storage::disk('public')->exists($cacheRelPath)) {
            $bytes = Storage::disk('public')->get($cacheRelPath);
            return response($bytes, 200, [
                'Content-Type' => 'image/jpeg',
                'Cache-Control' => 'public, max-age=604800',
            ]);
        }

        try {
            $resp = Http::timeout(5)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->get($url);

            if ($resp->successful() && !empty($resp->body())) {
                $contentType = $resp->header('Content-Type') ?: 'image/jpeg';
                if (str_starts_with($contentType, 'image/')) {
                    Storage::disk('public')->put($cacheRelPath, $resp->body());
                    return response($resp->body(), 200, [
                        'Content-Type' => $contentType,
                        'Cache-Control' => 'public, max-age=604800',
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::debug('Google avatar proxy fetch failed: ' . $e->getMessage());
        }

        // Clean SVG fallback with 200 OK so DevTools/UI never shows broken 429 errors
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
             . '<rect width="64" height="64" rx="32" fill="#064e3b"/>'
             . '<circle cx="32" cy="24" r="11" fill="#34d399"/>'
             . '<path d="M14 54c2-10 10-16 18-16s16 6 18 16" fill="#34d399"/>'
             . '</svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}