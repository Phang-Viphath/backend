<?php

namespace App\Models;

use App\Notifications\GuestResetPasswordNotification;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class Guests extends Model implements AuthenticatableContract, CanResetPasswordContract, JWTSubject
{
    use Authenticatable;
    use CanResetPassword;
    use HasFactory;
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'image',
        'google_id',
        'id_card_type',
        'id_card_number',
        'nationality',
        'gender',
        'dob',
        'address',
        'id_card_image',
        'id_verified_at',
        'id_verified_by',
        'loyalty_tier',
        'loyalty_points',
        'lifetime_spent',
    ];

    protected $casts = [
        'dob' => 'date',
        'id_verified_at' => 'datetime',
        'loyalty_points' => 'integer',
        'lifetime_spent' => 'float',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return ['type' => 'guest'];
    }

    /**
     * Guests have no remember-token column.
     */
    public function getRememberTokenName()
    {
        return null;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new GuestResetPasswordNotification($token));
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservations::class, 'guest_id');
    }

    public function historys(): HasMany
    {
        return $this->hasMany(Historys::class, 'guest_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'guest_id');
    }
}
