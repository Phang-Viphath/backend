<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PosOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'pos_item_id',
        'item_name',
        'price',
        'quantity',
        'subtotal',
        'notes',
    ];

    protected $casts = [
        'price' => 'float',
        'quantity' => 'integer',
        'subtotal' => 'float',
    ];

    public function order()
    {
        return $this->belongsTo(PosOrder::class, 'order_id');
    }

    public function item()
    {
        return $this->belongsTo(PosItem::class, 'pos_item_id');
    }
}
