<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class News extends Model
{
    use HasFactory;

    protected $fillable = [
        'temple_id',
        'title',
        'content',
        'image_url',
    ];

    /**
     * Get the temple that posted the news.
     */
    public function temple()
    {
        return $this->belongsTo(Temple::class);
    }
}
