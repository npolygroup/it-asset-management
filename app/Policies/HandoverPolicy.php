<?php

namespace App\Policies;

use App\Enums\TransactionStatus;
use App\Models\Handover;
use App\Models\User;

class HandoverPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('handover.view');
    }

    public function view(User $actor, Handover $handover): bool
    {
        return $actor->can('handover.view') && $actor->accessScope()->allowsUnit($handover->unit_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('handover.create');
    }

    /** Edit / complete / cancel a draft. */
    public function update(User $actor, Handover $handover): bool
    {
        return $actor->can('handover.create')
            && $actor->accessScope()->allowsUnit($handover->unit_id)
            && $handover->status === TransactionStatus::Draft;
    }

    /** Attach a scanned signed copy (also after completion). */
    public function attach(User $actor, Handover $handover): bool
    {
        return $actor->can('handover.create') && $actor->accessScope()->allowsUnit($handover->unit_id)
            && $handover->status !== TransactionStatus::Cancelled;
    }
}
