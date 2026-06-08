<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Models\BlockedTime;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenantContext = app(TenantContext::class);

        $tenant = Tenant::firstOrCreate(
            ['slug' => 'demo-spa'],
            [
                'name' => 'Demo Spa',
                'status' => Tenant::STATUS_ACTIVE,
                'settings' => [
                    'currency' => 'MXN',
                    'locale' => 'es-MX',
                ],
            ]
        );
        $tenantContext->set($tenant);

        $owner = User::firstOrCreate(
            ['email' => 'demo@bookify.test'],
            [
                'name' => 'Demo Owner',
                'password' => 'secret123',
            ]
        );

        if (! $owner->hasTenant($tenant->id)) {
            $owner->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);
        }

        $receptionist = User::firstOrCreate(
            ['email' => 'recepcion@bookify.test'],
            [
                'name' => 'Recepción Demo',
                'password' => 'secret123',
            ]
        );
        if (! $receptionist->hasTenant($tenant->id)) {
            $receptionist->tenants()->attach($tenant->id, ['role' => User::ROLE_RECEPTIONIST]);
        }

        if (Branch::where('tenant_id', $tenant->id)->exists()) {
            $this->command?->info('Demo data already exists for this tenant. Skipping.');

            return;
        }

        DB::transaction(function () use ($tenant, $owner) {
            $branch = Branch::create([
                'tenant_id' => $tenant->id,
                'name' => 'Sucursal Centro',
                'address' => 'Av. Reforma 123, Centro',
                'phone' => '+52 55 5555 5555',
                'timezone' => 'America/Mexico_City',
                'is_active' => true,
            ]);

            $services = collect([
                ['Corte de cabello', 30, 250, 'Estética', '#38bdf8'],
                ['Coloración', 90, 800, 'Estética', '#6366f1'],
                ['Manicura', 45, 200, 'Estética', '#f472b6'],
                ['Pedicura', 60, 280, 'Estética', '#a855f7'],
                ['Masaje relajante', 60, 600, 'Bienestar', '#10b981'],
            ])->map(fn ($s) => Service::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'name' => $s[0],
                'description' => 'Servicio de '.strtolower($s[0]).' con profesionales certificados.',
                'duration_minutes' => $s[1],
                'price' => $s[2],
                'category' => $s[3],
                'color' => $s[4],
                'is_active' => true,
            ]));

            $staffData = [
                ['Ana Estilista', 'Estilista', 'Ana', User::ROLE_STAFF],
                ['Carlos Colorista', 'Colorista', null, User::ROLE_STAFF],
                ['María Masajista', 'Terapeuta', null, User::ROLE_STAFF],
            ];

            $staffMembers = collect($staffData)->map(function ($row) use ($tenant, $branch, $services) {
                $user = null;
                if ($row[2]) {
                    $user = User::firstOrCreate(
                        ['email' => strtolower(str_replace(' ', '.', $row[0])).'@bookify.test'],
                        ['name' => $row[2], 'password' => 'secret123']
                    );
                    if (! $user->hasTenant($tenant->id)) {
                        $user->tenants()->attach($tenant->id, ['role' => $row[3]]);
                    }
                }

                $staff = Staff::create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $user?->id,
                    'branch_id' => $branch->id,
                    'name' => $row[0],
                    'specialty' => $row[1],
                    'bio' => 'Profesional con más de 5 años de experiencia.',
                    'is_active' => true,
                ]);

                foreach ($services as $service) {
                    $staff->services()->attach($service->id);
                }

                return $staff;
            });

            foreach ($staffMembers as $staff) {
                foreach ([1, 2, 3, 4, 5] as $day) {
                    WorkingHour::create([
                        'tenant_id' => $tenant->id,
                        'staff_id' => $staff->id,
                        'day_of_week' => $day,
                        'start_time' => '09:00:00',
                        'end_time' => '18:00:00',
                    ]);
                }
                WorkingHour::create([
                    'tenant_id' => $tenant->id,
                    'staff_id' => $staff->id,
                    'day_of_week' => 6,
                    'start_time' => '10:00:00',
                    'end_time' => '14:00:00',
                ]);
            }

            $customers = collect([
                ['Juan Pérez', 'juan@example.com', '+52 55 1234 5678'],
                ['María López', 'maria@example.com', '+52 55 2345 6789'],
                ['Pedro Ramírez', 'pedro@example.com', '+52 55 3456 7890'],
                ['Sofía Castillo', 'sofia@example.com', '+52 55 4567 8901'],
                ['Luis Mendoza', null, '+52 55 5678 9012'],
            ])->map(fn ($c) => Customer::create([
                'tenant_id' => $tenant->id,
                'name' => $c[0],
                'email' => $c[1],
                'phone' => $c[2],
            ]));

            $now = CarbonImmutable::now();

            $bookings = [
                [$now->subDays(3)->setTime(10, 0), BookingStatus::Completed],
                [$now->subDays(2)->setTime(11, 30), BookingStatus::Completed],
                [$now->subDay()->setTime(15, 0), BookingStatus::NoShow],
                [$now->setTime(10, 0), BookingStatus::Confirmed],
                [$now->addDay()->setTime(9, 30), BookingStatus::Confirmed],
                [$now->addDays(2)->setTime(14, 0), BookingStatus::Pending],
                [$now->addDays(3)->setTime(11, 0), BookingStatus::Pending],
                [$now->addDays(5)->setTime(16, 0), BookingStatus::Confirmed],
                [$now->subDays(5)->setTime(12, 0), BookingStatus::Cancelled],
            ];

            foreach ($bookings as [$startsAt, $status]) {
                $service = $services->random();
                $staff = $staffMembers->random();
                $customer = $customers->random();
                $endsAt = $startsAt->addMinutes($service->duration_minutes);

                Booking::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branch->id,
                    'service_id' => $service->id,
                    'staff_id' => $staff->id,
                    'customer_id' => $customer->id,
                    'user_id' => $owner->id,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'status' => $status,
                    'price' => $service->price,
                    'notes' => null,
                    'cancelled_at' => $status === BookingStatus::Cancelled ? $startsAt->subHour() : null,
                    'cancellation_reason' => $status === BookingStatus::Cancelled ? 'Cliente no pudo asistir' : null,
                ]);
            }

            $blockedStaff = $staffMembers->first();
            BlockedTime::create([
                'tenant_id' => $tenant->id,
                'staff_id' => $blockedStaff->id,
                'starts_at' => $now->addDays(7)->setTime(9, 0),
                'ends_at' => $now->addDays(7)->setTime(13, 0),
                'reason' => 'Capacitación',
            ]);
        });

        $this->command?->info("Demo seeded for tenant: {$tenant->slug}");
        $this->command?->info('Login: demo@bookify.test / secret123');
    }
}
