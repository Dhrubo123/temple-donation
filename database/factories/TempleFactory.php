<?php

namespace Database\Factories;

use App\Models\Temple;
use Illuminate\Database\Eloquent\Factories\Factory;

class TempleFactory extends Factory
{
    protected $model = Temple::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company() . ' Temple',
            'location' => fake()->address(),
        ];
    }
}
