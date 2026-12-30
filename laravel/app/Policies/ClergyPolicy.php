<?php

namespace App\Policies;

use App\Models\Clergy;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClergyPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function view(User $user, Clergy $clergy): bool
    {
        return $this->hasPermission($user, 'read') && $this->belongsToCurrentJurisdiction($user, $clergy);
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, Clergy $clergy): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $clergy);
    }

    public function delete(User $user, Clergy $clergy): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $clergy);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, Clergy $clergy): bool
    {
        $jurisdictionId = $user->currentTeam?->jurisdiction_id;

        if (! $jurisdictionId) {
            return false;
        }

        $contact = $clergy->relationLoaded('contact')
            ? $clergy->contact
            : $clergy->contact()->withoutGlobalScopes()->first();

        return $contact !== null && $contact->owner_jurisdiction_id === $jurisdictionId;
    }
}
