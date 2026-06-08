<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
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

class PeluqueriaSeeder extends Seeder
{
    public function run(): void
    {
        $tenantContext = app(TenantContext::class);

        $tenant = Tenant::firstOrCreate(
            ['slug' => 'peluqueria-maria'],
            [
                'name' => 'Peluquería María',
                'status' => Tenant::STATUS_ACTIVE,
                'settings' => [
                    'currency' => 'MXN',
                    'locale' => 'es-MX',
                ],
            ]
        );
        $tenantContext->set($tenant);

        $owner = User::firstOrCreate(
            ['email' => 'maria@peluqueria.test'],
            [
                'name' => 'María González',
                'password' => 'secret123',
            ]
        );
        if (! $owner->hasTenant($tenant->id)) {
            $owner->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);
        }

        $receptionist = User::firstOrCreate(
            ['email' => 'recepcion@peluqueria.test'],
            [
                'name' => 'Recepción Peluquería',
                'password' => 'secret123',
            ]
        );
        if (! $receptionist->hasTenant($tenant->id)) {
            $receptionist->tenants()->attach($tenant->id, ['role' => User::ROLE_RECEPTIONIST]);
        }

        if (Branch::where('tenant_id', $tenant->id)->exists()) {
            $this->command?->info("La peluquería '{$tenant->slug}' ya tiene datos. Saltando.");

            return;
        }

        DB::transaction(function () use ($tenant, $owner) {
            $branch = Branch::create([
                'tenant_id' => $tenant->id,
                'name' => 'Peluquería María — Centro',
                'address' => 'Calle Peluqueros 42',
                'phone' => '+52 55 9988 7766',
                'timezone' => 'America/Mexico_City',
                'is_active' => true,
            ]);

            $services = collect([
                ['Corte de cabello', 30, 150, '#38bdf8'],
                ['Peinado', 45, 220, '#f472b6'],
                ['Tinte y color', 90, 650, '#a855f7'],
            ])->map(fn ($s) => Service::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'name' => $s[0],
                'description' => null,
                'duration_minutes' => $s[1],
                'price' => $s[2],
                'category' => 'Estilismo',
                'color' => $s[3],
                'is_active' => true,
            ]));

            $stylistUser = User::firstOrCreate(
                ['email' => 'ana@peluqueria.test'],
                [
                    'name' => 'Ana Estilista',
                    'password' => 'secret123',
                ]
            );
            if (! $stylistUser->hasTenant($tenant->id)) {
                $stylistUser->tenants()->attach($tenant->id, ['role' => User::ROLE_STAFF]);
            }

            $stylist = Staff::create([
                'tenant_id' => $tenant->id,
                'user_id' => $stylistUser->id,
                'branch_id' => $branch->id,
                'name' => 'Ana Estilista',
                'specialty' => 'Cortes y color',
                'bio' => null,
                'is_active' => true,
            ]);

            foreach ($services as $service) {
                $stylist->services()->attach($service->id);
            }

            foreach ([1, 2, 3, 4, 5] as $day) {
                WorkingHour::create([
                    'tenant_id' => $tenant->id,
                    'staff_id' => $stylist->id,
                    'day_of_week' => $day,
                    'start_time' => '09:00:00',
                    'end_time' => '18:00:00',
                ]);
            }
            WorkingHour::create([
                'tenant_id' => $tenant->id,
                'staff_id' => $stylist->id,
                'day_of_week' => 6,
                'start_time' => '10:00:00',
                'end_time' => '14:00:00',
            ]);

            $clients = collect([
                ['Laura Pérez', 'laura@example.com', '+52 55 1111 2222'],
                ['Sofía Ruiz', 'sofia@example.com', '+52 55 3333 4444'],
            ])->map(fn ($c) => Customer::create([
                'tenant_id' => $tenant->id,
                'name' => $c[0],
                'email' => $c[1],
                'phone' => $c[2],
            ]));

            $now = CarbonImmutable::now();

            Booking::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'service_id' => $services[0]->id,
                'staff_id' => $stylist->id,
                'customer_id' => $clients[0]->id,
                'user_id' => $owner->id,
                'starts_at' => $now->addDay()->setTime(10, 0),
                'ends_at' => $now->addDay()->setTime(10, 30),
                'status' => BookingStatus::Confirmed,
                'price' => $services[0]->price,
                'notes' => null,
            ]);

            Booking::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'service_id' => $services[1]->id,
                'staff_id' => $stylist->id,
                'customer_id' => $clients[1]->id,
                'user_id' => $owner->id,
                'starts_at' => $now->addDays(2)->setTime(15, 30),
                'ends_at' => $now->addDays(2)->setTime(16, 15),
                'status' => BookingStatus::Pending,
                'price' => $services[1]->price,
                'notes' => 'Cliente nueva, primera visita',
            ]);
        });

        $this->command?->info("Peluquería '{$tenant->slug}' seedeada.");
        $this->command?->info('Owner:        maria@peluqueria.test / secret123');
        $this->command?->info('Recepción:   recepcion@peluqueria.test / secret123');
        $this->command?->info('Staff:        ana@peluqueria.test / secret123');
        $this->command?->info("URL pública:  /book/{$tenant->slug}");
    }
}
