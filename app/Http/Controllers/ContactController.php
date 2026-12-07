<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ContactController extends Controller
{
    public function sendMessage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:150',
            'phone' => 'nullable|string|max:30',
            'message' => 'required|string|max:2500',
        ]);

        $telegram = app(TelegramController::class);
        $telegram->sendContactNotification($validated);

        return response()->json([
            'message' => 'Your message has been sent successfully. We will contact you soon!',
        ]);
    }
}
