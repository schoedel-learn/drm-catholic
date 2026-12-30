<?php

namespace App\Policies;

use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class CalendarEventPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasPermission($user, 'read');
    }

    public function view(User $user, CalendarEvent $calendarEvent): bool
    {
        return $this->hasPermission($user, 'read') && $this->belongsToCurrentJurisdiction($user, $calendarEvent);
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, CalendarEvent $calendarEvent): bool
    {
        return $this->hasPermission($user, 'update') && $this->belongsToCurrentJurisdiction($user, $calendarEvent);
    }

    public function delete(User $user, CalendarEvent $calendarEvent): bool
    {
        return $this->hasPermission($user, 'delete') && $this->belongsToCurrentJurisdiction($user, $calendarEvent);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return (bool) ($user->currentTeam && $user->hasTeamPermission($user->currentTeam, $permission));
    }

    private function belongsToCurrentJurisdiction(User $user, CalendarEvent $calendarEvent): bool
    {
        return (bool) ($user->currentTeam?->jurisdiction_id
            && $calendarEvent->jurisdiction_id === $user->currentTeam->jurisdiction_id);
    }
}
