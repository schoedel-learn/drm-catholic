<?php

namespace App\Policies;

use App\Models\Form;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class FormPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function view(User $user, Form $form): bool
    {
        return $this->hasPermission($user, 'read') && $this->belongsToCurrentJurisdiction($user, $form);
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, Form $form): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $form);
    }

    public function delete(User $user, Form $form): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $form);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, Form $form): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && $form->jurisdiction_id === $user->currentTeam->jurisdiction_id);
    }
}
