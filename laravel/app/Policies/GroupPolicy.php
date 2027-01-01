<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class GroupPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function view(User $user, Group $group): bool
    {
        return $this->hasPermission($user, 'read') && $this->belongsToCurrentJurisdiction($user, $group);
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, Group $group): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $group);
    }

    public function delete(User $user, Group $group): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $group);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, Group $group): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && $group->jurisdiction_id === $user->currentTeam->jurisdiction_id);
    }
}
