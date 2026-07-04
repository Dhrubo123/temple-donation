<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;

    protected $fillable = [
        'temple_id',
        'title',
        'message',
        'image_url',
    ];

    /**
     * Get the temple that broadcast the notification.
     */
    public function temple()
    {
        return $this->belongsTo(Temple::class);
    }
}
