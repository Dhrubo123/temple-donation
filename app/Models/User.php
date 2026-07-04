<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens; // 🚀 Vital for creating Flutter & React tokens

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The columns that Laravel is allowed to insert data into.
     */
    protected $fillable = [
        'name',
        'email',
        'mobile',    // 📱 For Flutter mobile app login
        'password',
        'role',      // 💻 For Web Dashboard separation ('super_admin', 'temple_admin', 'donor')
        'temple_id', // 🛕 For tying individual admins to their specific temple
        'permissions', // 🔒 Permissions for temple admins
    ];

    /**
     * The attributes that should be hidden when sending JSON data out.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Automatically handles data casting.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed', // 🔒 Securely encrypts passwords automatically
            'permissions' => 'array', // Cast permissions JSON field to PHP array
        ];
    }

    /**
     * Get the temple this user/admin belongs to.
     */
    public function temple()
    {
        return $this->belongsTo(Temple::class);
    }

    /**
     * Get the donations made by this user (if donor).
     */
    public function donations()
    {
        return $this->hasMany(Donation::class, 'donor_id');
    }

    /**
     * Get the device tokens registered for this user (for push notifications).
     */
    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }
}