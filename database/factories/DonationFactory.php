<?php

namespace Database\Factories;

use App\Models\Donation;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class DonationFactory extends Factory
{
    protected $model = Donation::class;

    public function definition(): array
    {
        return [
            'temple_id' => Temple::factory(),
            'donor_id' => User::factory(),
            'amount' => fake()->randomFloat(2, 10, 500), // donation amount between 10 and 500
            'status' => 'completed',
            'donor_name' => fake()->name(),
            'donor_email' => fake()->safeEmail(),
            'payment_method' => fake()->randomElement(['bKash', 'Nagad', 'Rocket', 'Card']),
            'transaction_id' => 'TXN' . fake()->unique()->numerify('##########'),
            'created_at' => fake()->dateTimeBetween('-30 days', 'now'),
        ];
    }
}
