<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tenant $tenant;

    private Branch $branch;

    private Service $service;

    private Staff $staff;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($this->tenant);

        $this->user = User::factory()->create();
        $this->user->tenants()->attach($this->tenant->id, ['role' => User::ROLE_OWNER]);

        $this->branch = Branch::factory()->for($this->tenant)->create();
        $this->service = Service::factory()->for($this->tenant)->create([
            'branch_id' => $this->branch->id,
            'price' => 500,
        ]);
        $this->staff = Staff::factory()->for($this->tenant)->create([
            'branch_id' => $this->branch->id,
        ]);
        $this->customer = Customer::factory()->for($this->tenant)->create();
    }

    public function test_reports_bookings_returns_filtered_list(): void
    {
        Booking::factory()->for($this->tenant)->create([
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'status' => BookingStatus::Completed,
            'starts_at' => CarbonImmutable::now()->subDays(2),
            'price' => 500,
        ]);

        Booking::factory()->for($this->tenant)->create([
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'status' => BookingStatus::Cancelled,
            'starts_at' => CarbonImmutable::now()->subDays(1),
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->getJson('/api/reports/bookings')
            ->assertOk();

        $this->assertEquals(2, $response->json('totals.count'));
        $this->assertEquals(500.0, $response->json('totals.revenue'));
    }

    public function test_reports_summary_aggregates_by_branch_and_staff(): void
    {
        Booking::factory()->for($this->tenant)->count(3)->create([
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'status' => BookingStatus::Completed,
            'starts_at' => CarbonImmutable::now()->subDay(),
            'price' => 200,
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->getJson('/api/reports/summary')
            ->assertOk();

        $this->assertEquals(3, $response->json('totals.completed'));
        $this->assertEquals(600.0, $response->json('totals.revenue'));
        $this->assertCount(1, $response->json('by_branch'));
        $this->assertCount(1, $response->json('by_staff'));
        $this->assertCount(7, $response->json('by_weekday'));
    }

    public function test_csv_export_streams_response(): void
    {
        Booking::factory()->for($this->tenant)->count(2)->create([
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'status' => BookingStatus::Completed,
            'starts_at' => CarbonImmutable::now()->subDay(),
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->get('/api/reports/bookings.csv');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));

        $content = $response->streamedContent();
        $this->assertStringContainsString('ID,Inicio,Fin', $content);
        $this->assertStringContainsString($this->service->name, $content);
    }
}
