<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Backward-compatible pagination: without ?per_page the full list is returned
 * (as before); with ?per_page=N (max 100) a standard Laravel paginator is returned
 * ({ data, current_page, last_page, total, ... }).
 */
trait RespondsWithList
{
    protected function respondList(Request $request, $query): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 0);

        if ($perPage > 0) {
            return response()->json(
                $query->paginate(min($perPage, 100))->withQueryString()
            );
        }

        return response()->json($query->get());
    }
}
