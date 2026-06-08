<?php

namespace Database\Factories;

use App\Models\Staff;
use App\Models\Tenant;
use App\Models\WorkingHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkingHour>
 */
class WorkingHourFactory extends Factory
{
    protected $model = WorkingHour::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'staff_id' => Staff::factory(),
            'day_of_week' => fake()->numberBetween(1, 5),
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
        ];
    }

    public function forDay(int $day): static
    {
        return $this->state(fn () => ['day_of_week' => $day]);
    }

    public function morning(): static
    {
        return $this->state(fn () => [
            'start_time' => '08:00:00',
            'end_time' => '14:00:00',
        ]);
    }

    public function afternoon(): static
    {
        return $this->state(fn () => [
            'start_time' => '14:00:00',
            'end_time' => '20:00:00',
        ]);
    }
}
