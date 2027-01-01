<?php

namespace App\Policies;

use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ImportBatchPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function view(User $user, ImportBatch $batch): bool
    {
        return $this->hasPermission($user, 'read') && $this->belongsToCurrentJurisdiction($user, $batch);
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, ImportBatch $batch): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $batch);
    }

    public function delete(User $user, ImportBatch $batch): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $batch);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, ImportBatch $batch): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && (string) $batch->jurisdiction_id === (string) $user->currentTeam->jurisdiction_id);
    }
}
