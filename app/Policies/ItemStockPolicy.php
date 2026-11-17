<?php

namespace App\Policies;

use App\Models\ItemStock;
use App\Models\User;

class ItemStockPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('stock.view');
    }

    public function view(User $actor, ItemStock $stock): bool
    {
        return $actor->can('stock.view') && $actor->accessScope()->allowsUnit($stock->unit_id);
    }

    public function receive(User $actor): bool
    {
        return $actor->can('stock.manage');
    }

    public function adjust(User $actor, ItemStock $stock): bool
    {
        return $actor->can('stock.manage') && $actor->accessScope()->allowsUnit($stock->unit_id);
    }
}
