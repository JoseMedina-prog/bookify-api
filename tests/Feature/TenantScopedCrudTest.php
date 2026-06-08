<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantScopedCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_branches_index_is_tenant_scoped(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $user = User::factory()->create();
        $user->tenants()->attach($tenantA->id, ['role' => User::ROLE_OWNER]);
        app(TenantContext::class)->set($tenantA);

        Branch::factory()->for($tenantA)->create(['name' => 'A-Branch']);
        Branch::factory()->for($tenantB)->create(['name' => 'B-Branch']);

        $response = $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenantA->id])
            ->getJson('/api/branches')
            ->assertOk();

        $names = collect($response->json('branches'))->pluck('name')->all();
        $this->assertEquals(['A-Branch'], $names);
    }

    public function test_customers_create_validates_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $user->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);
        app(TenantContext::class)->set($tenant);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->postJson('/api/customers', [
                'name' => 'Test Customer',
                'email' => 'invalid-email',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_staff_create_requires_owner_or_admin(): void
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $owner->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);
        $staff->tenants()->attach($tenant->id, ['role' => User::ROLE_STAFF]);
        app(TenantContext::class)->set($tenant);

        $this->actingAs($staff)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->postJson('/api/staff', [
                'name' => 'Should fail',
            ])
            ->assertStatus(403);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->postJson('/api/staff', [
                'name' => 'New member',
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('name', 'New member');
    }
}
