<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VerificationFlag;
use Illuminate\Auth\Access\HandlesAuthorization;

class VerificationFlagPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function update(User $user, VerificationFlag $flag): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $flag);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, VerificationFlag $flag): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && (string) $flag->jurisdiction_id === (string) $user->currentTeam->jurisdiction_id);
    }
}
