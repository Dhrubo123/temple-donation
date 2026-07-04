<?php

namespace Database\Factories;

use App\Models\News;
use App\Models\Temple;
use Illuminate\Database\Eloquent\Factories\Factory;

class NewsFactory extends Factory
{
    protected $model = News::class;

    public function definition(): array
    {
        return [
            'temple_id' => Temple::factory(),
            'title' => fake()->sentence(6),
            'content' => fake()->paragraphs(3, true),
            'image_url' => fake()->imageUrl(640, 480, 'temple', true),
        ];
    }
}
