<?php

namespace App\Policies;

use App\Models\FormationProgram;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class FormationProgramPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function view(User $user, FormationProgram $program): bool
    {
        return $this->hasPermission($user, 'read') && $this->belongsToCurrentJurisdiction($user, $program);
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, FormationProgram $program): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $program);
    }

    public function delete(User $user, FormationProgram $program): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $program);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, FormationProgram $program): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && $program->jurisdiction_id === $user->currentTeam->jurisdiction_id);
    }
}
