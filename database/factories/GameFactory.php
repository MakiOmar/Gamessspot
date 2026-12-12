<?php

namespace Database\Factories;

use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;

class GameFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Game::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $games = [
            'The Last of Us',
            'God of War',
            'Uncharted 4',
            'Horizon Zero Dawn',
            'Spider-Man',
            'Red Dead Redemption 2',
            'Ghost of Tsushima',
            'Assassin’s Creed Valhalla',
            'Cyberpunk 2077',
            'FIFA 23'
        ];

        return [
            'title' => $this->faker->randomElement($games),
            'code' => strtoupper($this->faker->unique()->bothify('GAME-#####')),
            'product_type' => Game::TYPE_GAME,
            'console_family' => Game::CONSOLE_PLAYSTATION,
            'is_featured' => false,
            'full_price' => $this->faker->randomFloat(2, 30, 100),
            'xbox_signin_price' => 0,
            'xbox_signin_status' => false,
            'xbox_home_price' => 0,
            'xbox_home_status' => false,
            'ps4_primary_price' => $this->faker->randomFloat(2, 20, 80),
            'ps4_primary_status' => true,
            'ps4_secondary_price' => $this->faker->randomFloat(2, 10, 50),
            'ps4_secondary_status' => true,
            'ps4_offline_price' => $this->faker->randomFloat(2, 5, 40),
            'ps4_offline_status' => true,
            'ps5_primary_price' => $this->faker->randomFloat(2, 20, 80),
            'ps5_primary_status' => true,
            'ps5_secondary_price' => $this->faker->randomFloat(2, 10, 50),
            'ps5_secondary_status' => true,
            'ps5_offline_price' => $this->faker->randomFloat(2, 10, 50),
            'ps5_offline_status' => true,
            'ps4_image_url' => 'assets/uploads/default-game.webp',
            'ps5_image_url' => 'assets/uploads/default-game.webp',
        ];
    }

    public function featured(): static
    {
        return $this->state(fn () => [
            'is_featured' => true,
        ]);
    }

    public function subscription(): static
    {
        return $this->state(fn () => [
            'product_type' => Game::TYPE_SUBSCRIPTION,
            'title' => 'PlayStation Plus ' . $this->faker->randomElement(['Essential', 'Extra', 'Premium']),
        ]);
    }

    public function xbox(): static
    {
        return $this->state(fn () => [
            'console_family' => Game::CONSOLE_XBOX,
            'title' => 'Xbox ' . $this->faker->randomElement(['Forza', 'Halo', 'Gears']),
            'ps4_primary_status' => false,
            'ps4_secondary_status' => false,
            'ps4_offline_status' => false,
            'ps5_primary_status' => false,
            'ps5_secondary_status' => false,
            'ps5_offline_status' => false,
            'xbox_signin_status' => true,
            'xbox_signin_price' => 200,
            'xbox_home_status' => true,
            'xbox_home_price' => 150,
            'full_price' => 400,
            'xbox_image_url' => 'assets/uploads/default-game.webp',
        ]);
    }
}
