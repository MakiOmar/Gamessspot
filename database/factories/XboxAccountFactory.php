<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\XboxAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

class XboxAccountFactory extends Factory
{
    protected $model = XboxAccount::class;

    public function definition(): array
    {
        return array_merge([
            'mail' => $this->faker->unique()->safeEmail(),
            'password' => 'secret123',
            'region' => 'US',
            'cost' => 100,
            'birthdate' => '1990-01-01',
            'login_code' => 'CODE1 CODE2',
            'is_full' => true,
            'game_id' => Game::factory()->xbox(),
        ], XboxAccount::resolveInitialStocks());
    }
}
