<?php

namespace App\Http\Controllers;

use App\Models\HotelExpense;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ExpenseController extends Controller
{
    private function ensureTable(): void
    {
        if (!Schema::hasTable('hotel_expenses')) {
            Schema::create('hotel_expenses', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('category')->default('other')->index();
                $table->decimal('amount', 10, 2)->default(0);
                $table->date('expense_date')->index();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->string('recorded_by_name')->nullable();
                $table->timestamps();
            });
        }
    }

    public function index(Request $request): JsonResponse
    {
        $this->ensureTable();
        $query = HotelExpense::query()->orderByDesc('expense_date')->orderByDesc('id');

        if ($category = $request->query('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        if ($start = $request->query('start')) {
            $query->whereDate('expense_date', '>=', $start);
        }

        if ($end = $request->query('end')) {
            $query->whereDate('expense_date', '<=', $end);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhere('recorded_by_name', 'like', "%{$search}%");
            });
        }

        $expenses = $query->take(200)->get();

        return response()->json([
            'expenses' => $expenses,
            'total_amount' => round((float) $expenses->sum('amount'), 2),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureTable();
        $validated = $request->validate([
            'title'        => ['required', 'string', 'max:255'],
            'category'     => ['required', 'string', 'in:utilities,supplies,maintenance,salary,marketing,other'],
            'amount'       => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date'],
            'notes'        => ['nullable', 'string', 'max:1000'],
        ]);

        $user = auth('api')->user();

        $expense = HotelExpense::create([
            'title'            => trim($validated['title']),
            'category'         => $validated['category'],
            'amount'           => round((float) $validated['amount'], 2),
            'expense_date'     => $validated['expense_date'],
            'notes'            => $validated['notes'] ?? null,
            'recorded_by'      => $user?->id,
            'recorded_by_name' => $user?->name ?? 'Admin Staff',
        ]);

        return response()->json([
            'message' => 'Expense recorded successfully.',
            'expense' => $expense,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $expense = HotelExpense::findOrFail($id);

        $validated = $request->validate([
            'title'        => ['sometimes', 'required', 'string', 'max:255'],
            'category'     => ['sometimes', 'required', 'string', 'in:utilities,supplies,maintenance,salary,marketing,other'],
            'amount'       => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'expense_date' => ['sometimes', 'required', 'date'],
            'notes'        => ['nullable', 'string', 'max:1000'],
        ]);

        if (isset($validated['amount'])) {
            $validated['amount'] = round((float) $validated['amount'], 2);
        }

        $expense->update($validated);

        return response()->json([
            'message' => 'Expense updated successfully.',
            'expense' => $expense->fresh(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $expense = HotelExpense::findOrFail($id);
        $expense->delete();

        return response()->json(['message' => 'Expense deleted successfully.']);
    }
}
