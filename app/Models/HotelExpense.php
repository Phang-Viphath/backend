<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HotelExpense extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'category',
        'amount',
        'expense_date',
        'notes',
        'recorded_by',
        'recorded_by_name',
    ];

    protected $casts = [
        'amount' => 'float',
        'expense_date' => 'date:Y-m-d',
    ];
}
