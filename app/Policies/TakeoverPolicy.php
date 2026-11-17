<?php

namespace App\Policies;

use App\Models\Takeover;
use App\Models\User;

class TakeoverPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('takeover.view');
    }

    public function view(User $actor, Takeover $takeover): bool
    {
        return $actor->can('takeover.view') && $actor->accessScope()->allowsUnit($takeover->unit_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('takeover.create');
    }

    public function attach(User $actor, Takeover $takeover): bool
    {
        return $actor->can('takeover.create') && $actor->accessScope()->allowsUnit($takeover->unit_id);
    }
}
