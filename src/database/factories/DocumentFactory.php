<?php

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'original_name' => fake()->uuid().'.txt',
            'path' => 'storage/app/private/cuad/'.fake()->uuid().'.txt',
            'size' => fake()->numberBetween(1_000, 60_000),
            'hash' => hash('sha256', fake()->uuid()),
        ];
    }
}
