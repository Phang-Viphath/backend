<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'type',
        'value',
        'min_spend',
        'max_discount',
        'start_date',
        'end_date',
        'usage_limit',
        'used_count',
        'is_active',
        'description',
    ];

    protected $casts = [
        'value' => 'float',
        'min_spend' => 'float',
        'max_discount' => 'float',
        'is_active' => 'boolean',
        'used_count' => 'integer',
        'usage_limit' => 'integer',
    ];

    public function isValidForAmount(float $amount, ?string &$errorMsg = null): bool
    {
        if (!$this->is_active) {
            $errorMsg = 'This promo code is currently inactive.';
            return false;
        }

        $today = date('Y-m-d');
        if ($this->start_date && $today < $this->start_date) {
            $errorMsg = 'This promo code is not valid yet.';
            return false;
        }

        if ($this->end_date && $today > $this->end_date) {
            $errorMsg = 'This promo code has expired.';
            return false;
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            $errorMsg = 'This promo code has reached its maximum usage limit.';
            return false;
        }

        if ($this->min_spend !== null && $amount < $this->min_spend) {
            $errorMsg = "Minimum booking subtotal of \${$this->min_spend} is required for this code.";
            return false;
        }

        return true;
    }

    public function calculateDiscount(float $amount): float
    {
        if ($this->type === 'percentage') {
            $discount = round(($amount * $this->value) / 100, 2);
            if ($this->max_discount !== null && $discount > $this->max_discount) {
                $discount = $this->max_discount;
            }
            return min($discount, $amount);
        }

        // Fixed discount
        return min($this->value, $amount);
    }
}
