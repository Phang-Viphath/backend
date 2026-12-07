<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for creating / updating a room (admin).
 */
class RoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is already behind auth:api
    }

    /**
     * Amenities may arrive as an array, a JSON string (FormData) or a comma-separated string.
     */
    protected function prepareForValidation(): void
    {
        $amenities = $this->input('amenities');

        if (is_string($amenities)) {
            $decoded = json_decode($amenities, true);
            $amenities = is_array($decoded)
                ? $decoded
                : array_map('trim', explode(',', $amenities));
        }

        if (is_array($amenities)) {
            $amenities = array_values(array_unique(array_filter(
                array_map(fn ($a) => is_string($a) ? trim($a) : $a, $amenities),
                fn ($a) => is_string($a) && $a !== ''
            )));
            $this->merge(['amenities' => $amenities]);
        }
    }

    public function rules(): array
    {
        $roomId = $this->route('room');

        return [
            'number' => 'required|string|unique:rooms,number' . ($roomId ? ',' . $roomId : ''),
            'type' => 'required|string|max:100',
            'floor' => 'required|string|max:50',
            'capacity' => 'required|integer|min:1',
            'price' => 'required|numeric|min:0',
            'status' => ($roomId ? 'sometimes|' : 'required|') . 'in:available,occupied,cleaning,maintenance',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'description' => 'nullable|string|max:5000',
            'amenities' => 'nullable|array|max:50',
            'amenities.*' => 'string|max:100',
        ];
    }
}
