<?php

namespace App\Observers;

use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class TenantObserver
{
    /**
     * Handle the Model "creating" event.
     */
    public function creating(Model $model): void
    {
        if (! Auth::hasUser()) {
            return;
        }

        $jurisdictionId = Auth::user()->currentTeam?->jurisdiction_id;
        if (! $jurisdictionId) {
            return;
        }

        $column = TenantScope::TENANT_COLUMNS[$model::class] ?? null;
        if ($column && ! $model->{$column}) {
            $model->{$column} = $jurisdictionId;
        }
    }
}
