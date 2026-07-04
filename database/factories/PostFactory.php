<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\Temple;
use Illuminate\Database\Eloquent\Factories\Factory;

class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        return [
            'temple_id' => Temple::factory(),
            'content' => fake()->text(300),
        ];
    }
}
