<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostReaction extends Model
{
    use HasFactory;

    protected $table = 'post_reactions';

    protected $fillable = [
        'user_id',
        'post_id',
        'type',
    ];

    /**
     * Get the post that owns the reaction.
     */
    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * Get the user who authored the reaction.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
