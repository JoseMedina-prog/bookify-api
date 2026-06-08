<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_their_tenants(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $user->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);

        $this->actingAs($user)
            ->getJson('/api/tenants')
            ->assertOk()
            ->assertJsonCount(1, 'tenants')
            ->assertJsonPath('tenants.0.id', $tenant->id);
    }

    public function test_user_cannot_see_inactive_tenants(): void
    {
        $user = User::factory()->create();
        $activeTenant = Tenant::factory()->create();
        $inactiveTenant = Tenant::factory()->inactive()->create();
        $user->tenants()->attach($activeTenant->id, ['role' => User::ROLE_OWNER]);
        $user->tenants()->attach($inactiveTenant->id, ['role' => User::ROLE_OWNER]);

        $response = $this->actingAs($user)
            ->getJson('/api/tenants')
            ->assertOk()
            ->assertJsonCount(1, 'tenants');

        $this->assertEquals($activeTenant->id, $response->json('tenants.0.id'));
    }

    public function test_user_can_switch_to_their_tenant(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $user->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);

        $this->actingAs($user)
            ->postJson('/api/tenants/switch', ['tenant_id' => $tenant->id])
            ->assertOk()
            ->assertJsonPath('tenant.id', $tenant->id)
            ->assertJsonPath('role', User::ROLE_OWNER);

        $this->assertEquals($tenant->id, session('current_tenant_id'));
    }

    public function test_user_cannot_switch_to_tenant_they_dont_belong_to(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/tenants/switch', ['tenant_id' => $tenant->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id']);
    }

    public function test_current_requires_active_tenant_in_session(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $user->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);

        app(TenantContext::class)->set($tenant);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->getJson('/api/tenants/current')
            ->assertOk()
            ->assertJsonPath('tenant.id', $tenant->id)
            ->assertJsonPath('role', User::ROLE_OWNER);
    }
}
