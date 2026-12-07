<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithList;
use App\Models\Reservations;
use App\Models\Review;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    use RespondsWithList;

    /**
     * Public: reviews of one room (newest first).
     */
    public function roomReviews(Request $request, $roomId): JsonResponse
    {
        $query = Review::with('guest:id,name,image')
            ->where('room_id', $roomId)
            ->latest();

        return $this->respondList($request, $query);
    }

    /**
     * Guest: leave (or edit) a review for one of their own Checked Out reservations.
     */
    public function storeForReservation(Request $request, $reservationId): JsonResponse
    {
        $guest = auth('guest')->user();

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);

        $reservation = Reservations::where('id', $reservationId)
            ->where('guest_id', $guest->id)
            ->first();

        if (!$reservation) {
            return response()->json(['message' => 'Reservation not found'], 404);
        }
        if ($reservation->status !== 'Checked Out') {
            return response()->json(['message' => 'You can review a stay only after check-out.'], 422);
        }

        $review = Review::updateOrCreate(
            ['reservation_id' => $reservation->id],
            [
                'guest_id' => $guest->id,
                'room_id' => $reservation->room_id,
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]
        );

        return response()->json($review->load('guest:id,name,image'), $review->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Guest: all reviews written by the logged-in guest (to show them in booking history).
     */
    public function myReviews(): JsonResponse
    {
        $guest = auth('guest')->user();
        return response()->json(Review::where('guest_id', $guest->id)->latest()->get());
    }

    /**
     * Admin: all reviews. Optional ?room_id=, ?rating=, ?reply_status=, ?per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $query = Review::with(['guest:id,name,email,image', 'room:id,number,type', 'repliedByUser'])->latest();

        if ($request->filled('room_id')) {
            $query->where('room_id', (int) $request->query('room_id'));
        }
        if ($request->filled('rating')) {
            $query->where('rating', (int) $request->query('rating'));
        }
        if ($request->query('reply_status') === 'replied') {
            $query->whereNotNull('reply');
        } elseif ($request->query('reply_status') === 'awaiting') {
            $query->whereNull('reply');
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($w) use ($search) {
                $w->where('comment', 'like', "%{$search}%")
                    ->orWhere('reply', 'like', "%{$search}%")
                    ->orWhereHas('guest', function ($gq) use ($search) {
                        $gq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('room', function ($rq) use ($search) {
                        $rq->where('number', 'like', "%{$search}%");
                    });
            });
        }

        return $this->respondList($request, $query);
    }

    /**
     * Admin: reply to a guest review (or edit/clear reply).
     */
    public function reply(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'reply' => 'nullable|string|max:2000',
        ]);

        $review = Review::find($id);
        if (!$review) {
            return response()->json(['message' => 'Review not found'], 404);
        }

        $replyText = trim((string) ($validated['reply'] ?? ''));
        $adminUser = auth('api')->user();

        if ($replyText !== '') {
            $review->reply = $replyText;
            $review->replied_at = Carbon::now();
            $review->replied_by = $adminUser ? $adminUser->id : null;
        } else {
            $review->reply = null;
            $review->replied_at = null;
            $review->replied_by = null;
        }

        $review->save();

        return response()->json([
            'message' => $replyText !== '' ? 'Reply saved successfully' : 'Reply removed',
            'review' => $review->load(['guest:id,name,email,image', 'room:id,number,type', 'repliedByUser']),
        ]);
    }

    /**
     * Admin: remove an inappropriate review.
     */
    public function destroy($id): JsonResponse
    {
        $review = Review::find($id);
        if (!$review) {
            return response()->json(['message' => 'Review not found'], 404);
        }
        $review->delete();
        return response()->json(['message' => 'Review deleted']);
    }
}
