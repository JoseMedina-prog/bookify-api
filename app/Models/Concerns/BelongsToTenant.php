<?php

namespace App\Models\Concerns;

use App\Models\Scopes\TenantScope;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model) {
            if ($model->tenant_id !== null) {
                return;
            }
            $tenant = app(TenantContext::class)->current();
            if ($tenant === null) {
                return;
            }
            $model->tenant_id = $tenant->id;
        });
    }

    public function scopeForAllTenants(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }

    public function scopeForTenant(Builder $query, int $tenantId): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class)
            ->where($this->getTable().'.tenant_id', $tenantId);
    }

    public function initializeBelongsToTenant(): void
    {
        if (! Schema::hasColumn($this->getTable(), 'tenant_id')) {
            throw new \LogicException(
                static::class.' uses BelongsToTenant but the table '
                .$this->getTable().' does not have a tenant_id column.'
            );
        }
    }
}
