<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;

class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentTeam !== null;
    }

    public function create(User $user): bool
    {
        return $user->currentTeam !== null && $user->hasTeamPermission($user->currentTeam, 'create');
    }

    public function update(User $user, Activity $activity): bool
    {
        return $this->belongsToCurrentTenant($user, $activity)
            && $user->hasTeamPermission($user->currentTeam, 'update');
    }

    public function delete(User $user, Activity $activity): bool
    {
        return $this->belongsToCurrentTenant($user, $activity)
            && $user->hasTeamPermission($user->currentTeam, 'delete');
    }

    private function belongsToCurrentTenant(User $user, Activity $activity): bool
    {
        $team = $user->currentTeam;

        return $team !== null && (int) $activity->jurisdiction_id === (int) $team->jurisdiction_id;
    }
}
