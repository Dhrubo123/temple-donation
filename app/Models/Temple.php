<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Temple extends Model
{
    use HasFactory;

    // Tells Laravel it is safe to write data into these columns
    protected $fillable = [
        'name',
        'location',
        'bkash_number',
        'nagad_number',
        'bank_account',
        'bkash_qr_code',
        'nagad_qr_code',
    ];

    /**
     * Get the users/admins for this temple.
     */
    public function users()
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the donations made to this temple.
     */
    public function donations()
    {
        return $this->hasMany(Donation::class);
    }

    /**
     * Get the news articles posted by this temple.
     */
    public function news()
    {
        return $this->hasMany(News::class);
    }

    /**
     * Get the posts shared by this temple.
     */
    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Get the notifications broadcast by this temple.
     */
    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }
}