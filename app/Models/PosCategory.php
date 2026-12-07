<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PosCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'name_km',
        'icon',
        'sort_order',
        'is_active',
    ];

    public function items()
    {
        return $this->hasMany(PosItem::class, 'category_id')->orderBy('id', 'asc');
    }
}
