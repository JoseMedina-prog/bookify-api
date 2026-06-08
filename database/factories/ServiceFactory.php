<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        $name = fake()->randomElement([
            'Corte de cabello',
            'Coloración',
            'Manicura',
            'Pedicura',
            'Masaje relajante',
            'Tratamiento facial',
            'Depilación',
            'Consulta médica',
        ]);

        $colors = ['#38bdf8', '#6366f1', '#10b981', '#facc15', '#f87171', '#a855f7'];

        return [
            'tenant_id' => Tenant::factory(),
            'branch_id' => null,
            'name' => $name,
            'description' => fake()->sentence(8),
            'duration_minutes' => fake()->randomElement([30, 45, 60, 90, 120]),
            'price' => fake()->randomFloat(2, 100, 1500),
            'category' => fake()->randomElement(['Estética', 'Salud', 'Bienestar']),
            'color' => fake()->randomElement($colors),
            'is_active' => true,
        ];
    }
}
