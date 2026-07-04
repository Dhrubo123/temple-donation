<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Donation extends Model
{
    use HasFactory;

    protected $fillable = [
        'temple_id',
        'donor_id',
        'amount',
        'status',
        'donor_name',
        'donor_email',
        'payment_method',
        'transaction_id',
        'receipt_image_url',
    ];

    /**
     * Get the temple that received the donation.
     */
    public function temple()
    {
        return $this->belongsTo(Temple::class);
    }

    /**
     * Get the donor (user) who made the donation.
     */
    public function donor()
    {
        return $this->belongsTo(User::class, 'donor_id');
    }
}
