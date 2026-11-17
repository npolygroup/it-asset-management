<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('user.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->can('user.view') && $this->visible($actor, $target);
    }

    public function create(User $actor): bool
    {
        return $actor->can('user.create');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can('user.update') && $this->manages($actor, $target);
    }

    public function toggleStatus(User $actor, User $target): bool
    {
        return $this->update($actor, $target);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $actor->can('user.reset-password') && $this->manages($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->can('user.delete') && $this->manages($actor, $target);
    }

    public function viewLoginHistory(User $actor, User $target): bool
    {
        return $actor->id === $target->id || $this->view($actor, $target);
    }

    private function visible(User $actor, User $target): bool
    {
        return $actor->canSeeUser($target);
    }

    /**
     * Never yourself (no self-escalation / self-lockout), only users you can see,
     * and only users ranked below you, unless you are a Super Admin.
     */
    private function manages(User $actor, User $target): bool
    {
        if ($actor->id === $target->id || ! $this->visible($actor, $target)) {
            return false;
        }

        return $actor->isSuperAdmin() || $target->roleLevel() < $actor->roleLevel();
    }
}
