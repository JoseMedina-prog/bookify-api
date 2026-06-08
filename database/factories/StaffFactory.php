<?php

namespace Database\Factories;

use App\Models\Staff;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Staff>
 */
class StaffFactory extends Factory
{
    protected $model = Staff::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => null,
            'branch_id' => null,
            'name' => fake()->name(),
            'specialty' => fake()->randomElement([
                'Estilista',
                'Colorista',
                'Terapeuta',
                'Médico general',
                'Manicurista',
            ]),
            'bio' => fake()->sentence(10),
            'is_active' => true,
        ];
    }
}
