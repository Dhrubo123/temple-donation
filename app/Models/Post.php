<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use HasFactory;

    protected $fillable = [
        'temple_id',
        'content',
    ];

    /**
     * Get the temple that owns the post.
     */
    public function temple()
    {
        return $this->belongsTo(Temple::class);
    }

    /**
     * Get the images for the post.
     */
    public function images()
    {
        return $this->hasMany(PostImage::class);
    }

    /**
     * Get the comments for the post.
     */
    public function comments()
    {
        return $this->hasMany(PostComment::class);
    }

    /**
     * Get the reactions for the post.
     */
    public function reactions()
    {
        return $this->hasMany(PostReaction::class);
    }
}
