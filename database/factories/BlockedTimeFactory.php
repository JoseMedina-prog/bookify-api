<?php

namespace Database\Factories;

use App\Models\BlockedTime;
use App\Models\Staff;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BlockedTime>
 */
class BlockedTimeFactory extends Factory
{
    protected $model = BlockedTime::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('+1 day', '+2 weeks');
        $end = (clone $start)->modify('+'.fake()->numberBetween(1, 8).' hours');

        return [
            'tenant_id' => Tenant::factory(),
            'staff_id' => Staff::factory(),
            'starts_at' => $start,
            'ends_at' => $end,
            'reason' => fake()->randomElement(['Vacaciones', 'Médico', 'Capacitación', null]),
        ];
    }
}
