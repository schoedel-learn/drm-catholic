<?php

namespace App\Policies;

use App\Models\CustomField;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class CustomFieldPolicy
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

    public function delete(User $user, CustomField $customField): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $customField);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, CustomField $customField): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && $customField->jurisdiction_id === $user->currentTeam->jurisdiction_id);
    }
}
