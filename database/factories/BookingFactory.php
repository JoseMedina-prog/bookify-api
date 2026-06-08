<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    protected $model = Booking::class;

    public function definition(): array
    {
        $startsAt = CarbonImmutable::now()
            ->addDays(fake()->numberBetween(-7, 14))
            ->addMinutes(fake()->numberBetween(0, 13) * 30);

        $duration = fake()->randomElement([30, 45, 60, 90]);
        $endsAt = $startsAt->addMinutes($duration);

        $statuses = [
            BookingStatus::Pending->value,
            BookingStatus::Confirmed->value,
            BookingStatus::Completed->value,
            BookingStatus::Cancelled->value,
            BookingStatus::NoShow->value,
        ];

        $status = fake()->randomElement($statuses);

        return [
            'tenant_id' => Tenant::factory(),
            'branch_id' => Branch::factory(),
            'service_id' => Service::factory(),
            'staff_id' => Staff::factory(),
            'customer_id' => Customer::factory(),
            'user_id' => null,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $status,
            'price' => fake()->randomFloat(2, 100, 1500),
            'notes' => fake()->optional(0.2)->sentence(),
            'cancelled_at' => $status === BookingStatus::Cancelled->value ? $startsAt->subDay() : null,
            'cancellation_reason' => $status === BookingStatus::Cancelled->value
                ? fake()->sentence(4)
                : null,
        ];
    }

    public function upcoming(): static
    {
        return $this->state(fn () => [
            'starts_at' => CarbonImmutable::now()->addDays(fake()->numberBetween(1, 7)),
            'status' => BookingStatus::Pending->value,
        ]);
    }

    public function today(): static
    {
        return $this->state(fn () => [
            'starts_at' => CarbonImmutable::now()->addHours(2),
            'ends_at' => CarbonImmutable::now()->addHours(3),
            'status' => BookingStatus::Confirmed->value,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'starts_at' => CarbonImmutable::now()->subDays(2),
            'status' => BookingStatus::Completed->value,
        ]);
    }
}
