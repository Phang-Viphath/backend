<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PosItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'name',
        'name_km',
        'description',
        'description_km',
        'price',
        'image',
        'item_type',
        'is_available',
        'preparation_time_minutes',
    ];

    protected $casts = [
        'price' => 'float',
        'is_available' => 'boolean',
        'preparation_time_minutes' => 'integer',
    ];

    public function category()
    {
        return $this->belongsTo(PosCategory::class, 'category_id');
    }
}
