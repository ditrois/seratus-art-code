<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole(['admin', 'superadmin']);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->hasRole('superadmin')
            || ($actor->hasRole('admin') && $target->hasRole('operator') && ! $target->hasAnyRole(['admin', 'superadmin']));
    }

    public function delete(User $actor, User $target): bool
    {
        if ($actor->is($target) || ! $this->update($actor, $target)) {
            return false;
        }

        return ! $target->hasRole('superadmin') || User::role('superadmin')->count() > 1;
    }

    public function assignRole(User $actor, string $role, ?User $target = null): bool
    {
        if (! \App\Models\Role::where('name', $role)->where('guard_name', 'web')->exists()) {
            return false;
        }
        if (! $actor->hasRole('superadmin')) {
            return $actor->hasRole('admin') && $role === 'operator';
        }
        if ($target?->hasRole('superadmin') && $role !== 'superadmin') {
            return ! $actor->is($target) && User::role('superadmin')->count() > 1;
        }

        return true;
    }
}
