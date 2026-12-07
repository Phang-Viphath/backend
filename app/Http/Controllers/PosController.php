<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use App\Models\Reservations;
use App\Models\Room;

class PosController extends Controller
{
    private TelegramController $telegramController;

    public function __construct()
    {
        $this->telegramController = new TelegramController();
    }

    /**
     * Get the full menu (categories and items) for In-Room Dining & POS Terminal.
     */
    public function getMenu(Request $request): JsonResponse
    {
        $includeAll = auth('api')->check() || $request->boolean('all');

        $categories = PosCategory::query()
            ->when(!$includeAll, fn ($q) => $q->where('is_active', true))
            ->with(['items' => function ($q) use ($includeAll) {
                if (!$includeAll) {
                    $q->where('is_available', true);
                }
                $q->orderBy('id', 'asc');
            }])
            ->orderBy('sort_order', 'asc')
            ->get();

        $items = PosItem::with('category:id,name,name_km')
            ->when(!$includeAll, fn ($q) => $q->where('is_available', true))
            ->orderBy('id', 'asc')
            ->get();

        return response()->json([
            'categories' => $categories,
            'items' => $items,
        ]);
    }

    /**
     * Get dining orders scoped to the authenticated guest, or to the room's current active stay.
     */
    public function getRoomOrders(Request $request, string $roomNumber): JsonResponse
    {
        $guest = auth('guest')->user();
        $reservationId = $request->query('reservation_id');

        if ($guest) {
            $hasGuestCol = \Illuminate\Support\Facades\Schema::hasColumn('pos_orders', 'guest_id');
            $orders = PosOrder::where(function ($q) use ($guest, $hasGuestCol) {
                    if ($hasGuestCol) {
                        $q->where('guest_id', $guest->id)
                          ->orWhereHas('reservation', fn ($rq) => $rq->where('guest_id', $guest->id));
                    } else {
                        $q->whereHas('reservation', fn ($rq) => $rq->where('guest_id', $guest->id));
                    }
                    if (!empty($guest->name)) {
                        $q->orWhere(function ($nq) use ($guest) {
                            $nq->whereNull('reservation_id')
                               ->where('guest_name', $guest->name);
                        });
                    }
                })
                ->with('items')
                ->orderByDesc('id')
                ->take(20)
                ->get();

            return response()->json([
                'room_number' => $roomNumber,
                'scope' => 'guest',
                'orders' => $orders,
            ]);
        }

        // Unauthenticated in-room QR access: only show orders for the room's current active stay if authorized, otherwise empty
        if (!app(\App\Services\RoomQrTokenService::class)->authorizeRoomAccess($request, $roomNumber)) {
            return response()->json([
                'room_number' => $roomNumber,
                'scope' => 'restricted',
                'orders' => [],
            ]);
        }

        $room = \App\Models\Room::where('number', $roomNumber)->first();
        $activeReservation = $room
            ? Reservations::where('room_id', $room->id)
                ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(status)'), ['checked-in', 'checked in', 'confirmed'])
                ->latest('id')
                ->first()
            : null;

        if (!$activeReservation) {
            return response()->json([
                'room_number' => $roomNumber,
                'scope' => 'none',
                'orders' => [],
            ]);
        }

        $orders = PosOrder::where('reservation_id', $activeReservation->id)
            ->with('items')
            ->orderByDesc('id')
            ->take(20)
            ->get();

        return response()->json([
            'room_number' => $roomNumber,
            'scope' => 'active_stay',
            'orders' => $orders,
        ]);
    }

    /**
     * Place an In-Room Dining or Front Desk POS order.
     */
    public function storeOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_number'          => ['required', 'string', 'max:20'],
            'reservation_id'       => ['nullable', 'integer', 'exists:reservations,id'],
            'guest_name'           => ['nullable', 'string', 'max:100'],
            'order_source'         => ['nullable', 'string', 'in:in_room_concierge,front_desk_pos,restaurant'],
            'payment_status'       => ['nullable', 'string', 'in:charged_to_room,paid_cash,paid_khqr'],
            'special_instructions' => ['nullable', 'string', 'max:1000'],
            'items'                => ['required', 'array', 'min:1'],
            'items.*.pos_item_id'  => ['required', 'integer', 'exists:pos_items,id'],
            'items.*.quantity'     => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes'        => ['nullable', 'string', 'max:255'],
        ]);

        $roomNumber = trim($validated['room_number']);
        $orderSource = $validated['order_source'] ?? 'in_room_concierge';
        $paymentStatus = $validated['payment_status'] ?? 'charged_to_room';

        // Staff-only sources require staff authentication; charging to a room bill requires QR token or active guest
        if (in_array($orderSource, ['front_desk_pos', 'restaurant'], true)) {
            if (!auth('api')->check()) {
                return response()->json(['message' => 'Staff authentication required for POS orders.'], 401);
            }
        } elseif ($paymentStatus === 'charged_to_room' && !app(\App\Services\RoomQrTokenService::class)->authorizeRoomAccess($request, $roomNumber)) {
            return response()->json([
                'message' => 'Invalid or missing room QR token. Please scan the QR code in your room or sign in to charge to room.',
            ], 403);
        }

        // Detect or verify active reservation for this room
        $reservation = null;
        if (!empty($validated['reservation_id'])) {
            $reservation = Reservations::with(['guest', 'room'])->find($validated['reservation_id']);
        }

        if (!$reservation) {
            $today = Carbon::today()->toDateString();
            $reservation = Reservations::with(['guest', 'room'])
                ->whereHas('room', function ($q) use ($roomNumber) {
                    $q->where('number', $roomNumber);
                })
                ->whereIn('status', ['Confirmed', 'Checked In'])
                ->where('check_in', '<=', $today)
                ->where('check_out', '>=', $today)
                ->orderByDesc('id')
                ->first();
        }

        $authGuest = auth('guest')->user();
        if (!$reservation && $authGuest) {
            $reservation = Reservations::with(['guest', 'room'])
                ->where('guest_id', $authGuest->id)
                ->whereHas('room', function ($q) use ($roomNumber) {
                    $q->where('number', $roomNumber);
                })
                ->whereIn('status', ['Confirmed', 'Checked In'])
                ->orderByDesc('id')
                ->first();
        }

        $guestName = !empty($validated['guest_name'])
            ? trim($validated['guest_name'])
            : ($reservation?->guest?->name ?? $authGuest?->name ?? "Guest Room #{$roomNumber}");

        try {
            return DB::transaction(function () use ($validated, $roomNumber, $guestName, $reservation, $orderSource, $paymentStatus) {
                // Fetch items and verify prices securely on the server
                $itemIds = collect($validated['items'])->pluck('pos_item_id')->unique();
                $posItems = PosItem::whereIn('id', $itemIds)->get()->keyBy('id');

                $subtotal = 0.0;
                $orderItemsData = [];

                foreach ($validated['items'] as $rawItem) {
                    $itemModel = $posItems->get($rawItem['pos_item_id']);
                    if (!$itemModel) continue;

                    $qty = (int) $rawItem['quantity'];
                    $price = (float) $itemModel->price;
                    $lineTotal = round($price * $qty, 2);
                    $subtotal += $lineTotal;

                    $orderItemsData[] = [
                        'pos_item_id' => $itemModel->id,
                        'item_name'   => $itemModel->name,
                        'price'       => $price,
                        'quantity'    => $qty,
                        'subtotal'    => $lineTotal,
                        'notes'       => $rawItem['notes'] ?? null,
                    ];
                }

                $tax = 0.00; // Tax can be adjusted per hotel policy
                $total = round($subtotal + $tax, 2);
                $orderNumber = 'ORD-' . date('ymd') . '-' . strtoupper(Str::random(4));

                $authGuest = auth('guest')->user();
                $resolvedGuestId = $reservation?->guest_id ?? $authGuest?->id;
                $resolvedGuestName = !empty($validated['guest_name'])
                    ? trim($validated['guest_name'])
                    : ($reservation?->guest?->name ?? $authGuest?->name ?? "Guest Room #{$roomNumber}");

                $orderPayload = [
                    'order_number'         => $orderNumber,
                    'reservation_id'       => $reservation?->id,
                    'room_number'          => $roomNumber,
                    'guest_name'           => $resolvedGuestName,
                    'order_source'         => $orderSource,
                    'status'               => 'pending',
                    'payment_status'       => $paymentStatus,
                    'subtotal'             => $subtotal,
                    'tax'                  => $tax,
                    'total'                => $total,
                    'special_instructions' => $validated['special_instructions'] ?? null,
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('pos_orders', 'guest_id')) {
                    $orderPayload['guest_id'] = $resolvedGuestId;
                }

                $order = PosOrder::create($orderPayload);

                foreach ($orderItemsData as $line) {
                    $line['order_id'] = $order->id;
                    PosOrderItem::create($line);
                }

                // If charged to room, seamlessly sync into reservation extra charges so checkout settlement includes it
                if ($paymentStatus === 'charged_to_room' && $reservation) {
                    $currentMinibar = (float) ($reservation->minibar_charges ?? 0);
                    $reservation->minibar_charges = round($currentMinibar + $total, 2);
                    $reservation->save();
                }

                $order->load('items');

                // Create in-app Hotel Notification for Admin Bell
                try {
                    \App\Models\HotelNotification::create([
                        'type'           => 'pos_order',
                        'title'          => "🍽️ New Order #{$order->order_number} – Room #{$order->room_number}",
                        'body'           => "{$guestName} ordered {$order->items->count()} item(s) (\${$order->total}).",
                        'reservation_id' => $reservation?->id,
                        'is_read'        => false,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Failed to create POS in-app notification: ' . $e->getMessage());
                }

                // Dispatch Telegram notification to hotel staff
                $this->sendOrderTelegramNotification($order, $reservation);

                return response()->json([
                    'message' => 'Dining order placed successfully! Room service is preparing your order.',
                    'order'   => $order,
                ], 201);
            });
        } catch (\Throwable $e) {
            Log::error('POS order creation failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to place order: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Admin: Fetch all orders with filtering and pagination.
     */
    public function getAdminOrders(Request $request): JsonResponse
    {
        $query = PosOrder::with(['items', 'reservation.guest'])->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('room')) {
            $query->where('room_number', 'like', '%' . $request->query('room') . '%');
        }

        if ($request->filled('search')) {
            $s = $request->query('search');
            $query->where(function ($q) use ($s) {
                $q->where('order_number', 'like', "%{$s}%")
                  ->orWhere('guest_name', 'like', "%{$s}%")
                  ->orWhere('room_number', 'like', "%{$s}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $orders = $query->paginate($perPage)->withQueryString();

        // Compute quick stats
        $stats = [
            'pending'   => PosOrder::where('status', 'pending')->count(),
            'preparing' => PosOrder::where('status', 'preparing')->count(),
            'delivered' => PosOrder::where('status', 'delivered')->whereDate('created_at', Carbon::today())->count(),
            'today_sales' => (float) PosOrder::whereIn('status', ['preparing', 'delivered'])
                ->whereDate('created_at', Carbon::today())
                ->sum('total'),
        ];

        return response()->json([
            'orders' => $orders,
            'stats'  => $stats,
        ]);
    }

    /**
     * Admin: Update order status (pending -> preparing -> delivered -> cancelled).
     */
    public function updateOrderStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,preparing,delivered,cancelled'],
        ]);

        $order = PosOrder::with('items')->findOrFail($id);
        $order->status = $validated['status'];

        if ($validated['status'] === 'delivered' && !$order->delivered_at) {
            $order->delivered_at = now();
        }

        $order->save();

        return response()->json([
            'message' => "Order #{$order->order_number} status updated to {$order->status}.",
            'order'   => $order,
        ]);
    }

    /**
     * Admin: Manage POS Menu Items (Create / Update / Toggle / Delete).
     */
    private function uploadPosImage(\Illuminate\Http\UploadedFile $file): ?string
    {
        try {
            $s3 = app(\App\Services\S3Service::class);
            $upload = $s3->uploadImage($file->getRealPath(), 'pos');
            if (!empty($upload['url'])) {
                return $upload['url'];
            }
        } catch (\Throwable $e) {
            Log::warning('POS S3 upload failed, falling back to local public storage: ' . $e->getMessage());
        }

        $path = $file->store('pos', 'public');
        return $path ? asset('storage/' . $path) : null;
    }

    private function deletePosImageIfS3(?string $imageUrl): void
    {
        if (empty($imageUrl)) return;
        try {
            if (str_contains($imageUrl, 'amazonaws.com')) {
                app(\App\Services\S3Service::class)->deleteImage($imageUrl);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to delete POS image from S3: ' . $e->getMessage());
        }
    }

    public function storeMenuItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id'              => ['nullable', 'integer', 'exists:pos_categories,id'],
            'name'                     => ['required', 'string', 'max:150'],
            'name_km'                  => ['nullable', 'string', 'max:150'],
            'description'              => ['nullable', 'string', 'max:500'],
            'description_km'           => ['nullable', 'string', 'max:500'],
            'price'                    => ['required', 'numeric', 'min:0.01'],
            'item_type'                => ['required', 'string', 'in:dining,beverage,minibar,service'],
            'image'                    => $request->hasFile('image') ? ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,image/avif,image/bmp', 'max:5120'] : ['nullable', 'string', 'max:500'],
            'image_url'                => ['nullable', 'string', 'max:500'],
            'is_available'             => ['nullable', 'boolean'],
            'preparation_time_minutes' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $this->uploadPosImage($request->file('image'));
        } elseif (!empty($validated['image_url'])) {
            $validated['image'] = trim($validated['image_url']);
        }
        unset($validated['image_url']);

        $item = PosItem::create($validated);
        return response()->json(['message' => 'Menu item created successfully', 'item' => $item], 201);
    }

    public function updateMenuItem(Request $request, int $id): JsonResponse
    {
        $item = PosItem::findOrFail($id);
        $validated = $request->validate([
            'category_id'              => ['nullable', 'integer', 'exists:pos_categories,id'],
            'name'                     => ['required', 'string', 'max:150'],
            'name_km'                  => ['nullable', 'string', 'max:150'],
            'description'              => ['nullable', 'string', 'max:500'],
            'description_km'           => ['nullable', 'string', 'max:500'],
            'price'                    => ['required', 'numeric', 'min:0.01'],
            'item_type'                => ['required', 'string', 'in:dining,beverage,minibar,service'],
            'image'                    => $request->hasFile('image') ? ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,image/avif,image/bmp', 'max:5120'] : ['nullable', 'string', 'max:500'],
            'image_url'                => ['nullable', 'string', 'max:500'],
            'remove_image'             => ['nullable', 'boolean'],
            'is_available'             => ['nullable', 'boolean'],
            'preparation_time_minutes' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($request->boolean('remove_image')) {
            $this->deletePosImageIfS3($item->image);
            $validated['image'] = null;
        } elseif ($request->hasFile('image')) {
            $this->deletePosImageIfS3($item->image);
            $validated['image'] = $this->uploadPosImage($request->file('image'));
        } elseif (array_key_exists('image_url', $validated) && $validated['image_url'] !== null) {
            $trimmed = trim((string) $validated['image_url']);
            $validated['image'] = $trimmed !== '' ? $trimmed : null;
        }
        unset($validated['image_url'], $validated['remove_image']);

        $item->update($validated);
        return response()->json(['message' => 'Menu item updated successfully', 'item' => $item]);
    }

    public function toggleItemAvailability(int $id): JsonResponse
    {
        $item = PosItem::findOrFail($id);
        $item->is_available = !$item->is_available;
        $item->save();

        return response()->json([
            'message' => "Item '{$item->name}' is now " . ($item->is_available ? 'Available' : 'Sold Out'),
            'item'    => $item,
        ]);
    }

    public function deleteMenuItem(int $id): JsonResponse
    {
        $item = PosItem::findOrFail($id);
        if (PosOrderItem::where('pos_item_id', $id)->exists()) {
            // Keep historical order integrity by marking unavailable if already ordered, or allow delete if unused
            return response()->json([
                'message' => 'Cannot delete menu item that has existing order history. Mark it as Sold Out instead.',
            ], 422);
        }

        $this->deletePosImageIfS3($item->image);
        $item->delete();
        return response()->json(['message' => 'Menu item deleted successfully.']);
    }

    /**
     * Admin: Manage POS Categories (Create / Update / Delete).
     */
    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'       => ['required', 'string', 'max:100'],
            'name_km'    => ['nullable', 'string', 'max:100'],
            'icon'       => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active'  => ['nullable', 'boolean'],
        ]);

        $category = PosCategory::create([
            'name'       => $validated['name'],
            'name_km'    => $validated['name_km'] ?? null,
            'icon'       => $validated['icon'] ?? 'restaurant_menu',
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active'  => $validated['is_active'] ?? true,
        ]);

        return response()->json(['message' => 'Category created successfully.', 'category' => $category], 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = PosCategory::findOrFail($id);
        $validated = $request->validate([
            'name'       => ['required', 'string', 'max:100'],
            'name_km'    => ['nullable', 'string', 'max:100'],
            'icon'       => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active'  => ['nullable', 'boolean'],
        ]);

        $category->update($validated);
        return response()->json(['message' => 'Category updated successfully.', 'category' => $category]);
    }

    public function deleteCategory(int $id): JsonResponse
    {
        $category = PosCategory::findOrFail($id);
        if ($category->items()->exists()) {
            return response()->json([
                'message' => 'Cannot delete category that still has menu items. Reassign or remove its items first.',
            ], 422);
        }

        $category->delete();
        return response()->json(['message' => 'Category deleted successfully.']);
    }

    private function sendOrderTelegramNotification(PosOrder $order, ?Reservations $res): void
    {
        try {
            $itemsSummary = '';
            foreach ($order->items as $item) {
                $itemsSummary .= "• {$item->quantity}x {$item->item_name} (\${$item->price}) - \${$item->subtotal}\n";
                if ($item->notes) {
                    $itemsSummary .= "  ↳ Note: _{$item->notes}_\n";
                }
            }

            $sourceLabel = $order->order_source === 'in_room_concierge' ? '🛎️ In-Room Dining' : '🖥️ Front Desk POS';
            $paymentLabel = $order->payment_status === 'charged_to_room' ? '💳 Charged to Room Folio' : strtoupper($order->payment_status);

            $text = "🍽️ *NEW HOTEL DINING / POS ORDER*\n\n"
                  . "• *Order*: `{$order->order_number}`\n"
                  . "• *Room*: *#{$order->room_number}*\n"
                  . "• *Guest*: *{$order->guest_name}*\n"
                  . "• *Channel*: {$sourceLabel}\n"
                  . "• *Payment*: {$paymentLabel}\n\n"
                  . "*Order Items:*\n{$itemsSummary}\n"
                  . "💰 *Total Amount*: *\${$order->total}*\n";

            if ($order->special_instructions) {
                $text .= "📝 *Instructions*: _{$order->special_instructions}_\n";
            }

            $text .= "\n⏱️ *Ordered at*: " . now()->format('Y-m-d H:i:s');

            $chatId = config('services.telegram-bot-api.chat_id');
            $botToken = config('services.telegram-bot-api.token');

            if ($chatId && $botToken) {
                \App\Jobs\SendTelegramMessageJob::dispatch(
                    (string) $botToken,
                    (string) $chatId,
                    $text,
                    'Markdown',
                    ['type' => 'pos_order', 'order_id' => $order->id]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to send Telegram dining order notification: ' . $e->getMessage());
        }
    }
}
