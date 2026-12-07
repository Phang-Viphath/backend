<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Audit log: records every create / update / delete request made by an admin user
 * (who, what, when, from where, and whether it succeeded).
 */
class LogAdminActivity
{
    private const SECRET_KEYS = [
        'password', 'password_confirmation', 'current_password', 'new_password',
        'token', 'image', '_method',
    ];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $response;
        }

        try {
            $user = auth('api')->user();
            if (!$user) {
                return $response;
            }

            $method = strtoupper($request->input('_method', $request->method()));
            $action = match ($method) {
                'POST' => 'created',
                'PUT', 'PATCH' => 'updated',
                'DELETE' => 'deleted',
                default => strtolower($method),
            };

            // e.g. api/v1/rooms/12 -> "rooms #12"
            $segments = array_values(array_filter(
                explode('/', preg_replace('#^api/(v1/)?#', '', $request->path())),
                fn ($s) => $s !== ''
            ));
            $subject = $segments[0] ?? $request->path();
            if (isset($segments[1]) && ctype_digit($segments[1])) {
                $subject .= ' #' . $segments[1];
            }

            $payload = collect($request->except(self::SECRET_KEYS))
                ->reject(fn ($v) => $v instanceof \Illuminate\Http\UploadedFile)
                ->all();

            ActivityLog::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'method' => $method,
                'path' => substr($request->path(), 0, 255),
                'action' => $action,
                'subject' => substr($subject, 0, 255),
                'payload' => $payload ?: null,
                'status_code' => $response->getStatusCode(),
                'ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Activity log failed: ' . $e->getMessage());
        }

        return $response;
    }
}
