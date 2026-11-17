<?php

namespace App\Services\Asset;

use App\Enums\StockMovementType;
use App\Models\DeviceCategory;
use App\Models\ItemStock;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock of quantity-tracked items (laptop bags, pen drives …) per unit.
 * Every change to quantity_on_hand is written to the stock_movements ledger
 * under a row lock, so the balance can never go negative or drift.
 */
class StockService
{
    public function receive(User $actor, Unit $unit, DeviceCategory $category, int $quantity, ?string $remarks): StockMovement
    {
        if ($category->is_serialized) {
            throw ValidationException::withMessages(['device_category_id' => 'Serialized items are registered as devices, not stock.']);
        }

        if (! $actor->accessScope()->allowsUnit($unit->id)) {
            throw ValidationException::withMessages(['unit_id' => 'The selected unit is invalid.']);
        }

        return DB::transaction(function () use ($actor, $unit, $category, $quantity, $remarks) {
            $stock = ItemStock::withoutGlobalScopes()->firstOrCreate(
                ['unit_id' => $unit->id, 'device_category_id' => $category->id],
                ['organization_id' => $unit->organization_id],
            );

            return $this->move($actor, $stock, StockMovementType::Receive, $quantity, $remarks);
        });
    }

    /** Manual correction: AdjustIn / AdjustOut / WriteOff. */
    public function adjust(User $actor, ItemStock $stock, StockMovementType $type, int $quantity, string $remarks): StockMovement
    {
        if (! in_array($type, [StockMovementType::AdjustIn, StockMovementType::AdjustOut, StockMovementType::WriteOff], true)) {
            throw ValidationException::withMessages(['type' => 'Invalid adjustment type.']);
        }

        return DB::transaction(fn () => $this->move($actor, $stock, $type, $quantity, $remarks));
    }

    /**
     * Core ledger write. Also used by handover (Issue) and takeover (Return) in Phase 5.
     * Must run inside a transaction.
     */
    public function move(User $actor, ItemStock $stock, StockMovementType $type, int $quantity, ?string $remarks, ?Model $reference = null): StockMovement
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be at least 1.']);
        }

        $locked = ItemStock::withoutGlobalScopes()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
        $delta = in_array($type, [StockMovementType::Receive, StockMovementType::Return, StockMovementType::AdjustIn], true)
            ? $quantity
            : -$quantity;

        $balance = $locked->quantity_on_hand + $delta;

        if ($balance < 0) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$locked->quantity_on_hand} in stock.",
            ]);
        }

        $locked->forceFill(['quantity_on_hand' => $balance])->save();

        $movement = (new StockMovement)->forceFill([
            'item_stock_id' => $locked->id,
            'organization_id' => $locked->organization_id,
            'unit_id' => $locked->unit_id,
            'type' => $type,
            'quantity_change' => $delta,
            'balance_after' => $balance,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'remarks' => $remarks ? mb_substr($remarks, 0, 255) : null,
            'performed_by' => $actor->id,
            'created_at' => now(),
        ]);
        $movement->save();

        activity('stock')->causedBy($actor)->performedOn($locked)->event('stock_'.$type->value)
            ->withProperties(['change' => $delta, 'balance' => $balance])
            ->log("{$type->label()}: {$delta} (balance {$balance})");

        return $movement;
    }
}
