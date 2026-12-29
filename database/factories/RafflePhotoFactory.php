<?php

namespace Database\Factories;

use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RafflePhoto>
 */
class RafflePhotoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raffle_id' => Raffle::factory(),
            'path' => 'raffles/1/'.Str::random(20).'.jpg',
            'position' => 0,
        ];
    }
}
