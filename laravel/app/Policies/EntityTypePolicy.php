<?php

namespace App\Policies;

use App\Models\EntityType;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class EntityTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, EntityType $entityType): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $entityType);
    }

    public function delete(User $user, EntityType $entityType): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $entityType);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, EntityType $entityType): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && $entityType->jurisdiction_id === $user->currentTeam->jurisdiction_id);
    }
}
