<?php

namespace Tests\Feature\Asset;

use App\Models\DeviceCategory;
use App\Models\ItemStock;
use App\Models\StockMovement;
use Tests\TestCase;

class StockTest extends TestCase
{
    public function test_receive_creates_stock_and_ledger_entry(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $bag = DeviceCategory::factory()->create(['is_serialized' => false]);
        $officer = $this->makeUser('it-officer', [$unit]);

        $this->actingAs($officer)->post(route('stock.receive'), ['unit_id' => $unit->id, 'device_category_id' => $bag->id, 'quantity' => 10])->assertRedirect();
        $this->actingAs($officer)->post(route('stock.receive'), ['unit_id' => $unit->id, 'device_category_id' => $bag->id, 'quantity' => 5])->assertRedirect();

        $stock = ItemStock::firstOrFail();
        $this->assertSame(15, $stock->quantity_on_hand);
        $this->assertSame([10, 15], StockMovement::orderBy('id')->pluck('balance_after')->all());
    }

    public function test_stock_cannot_go_negative(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $bag = DeviceCategory::factory()->create(['is_serialized' => false]);
        $manager = $this->makeUser('it-manager', [$unit]);
        $this->actingAs($manager)->post(route('stock.receive'), ['unit_id' => $unit->id, 'device_category_id' => $bag->id, 'quantity' => 3]);
        $stock = ItemStock::firstOrFail();

        $this->actingAs($manager)->post(route('stock.adjust', $stock), ['type' => 'adjust_out', 'quantity' => 4, 'remarks' => 'Count'])
            ->assertSessionHasErrors('quantity');
        $this->assertSame(3, $stock->fresh()->quantity_on_hand);

        $this->actingAs($manager)->post(route('stock.adjust', $stock), ['type' => 'write_off', 'quantity' => 1, 'remarks' => 'Torn'])->assertRedirect();
        $this->assertSame(2, $stock->fresh()->quantity_on_hand);
    }

    public function test_serialized_category_and_foreign_unit_are_rejected(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $laptop = DeviceCategory::factory()->create(['is_serialized' => true]);
        $bag = DeviceCategory::factory()->create(['is_serialized' => false]);
        $officer = $this->makeUser('it-officer', [$unitA]);

        $this->actingAs($officer)->post(route('stock.receive'), ['unit_id' => $unitA->id, 'device_category_id' => $laptop->id, 'quantity' => 1])
            ->assertSessionHasErrors('device_category_id');
        $this->actingAs($officer)->post(route('stock.receive'), ['unit_id' => $unitB->id, 'device_category_id' => $bag->id, 'quantity' => 1])
            ->assertNotFound();
    }

    public function test_stock_of_another_unit_returns_404(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $bag = DeviceCategory::factory()->create(['is_serialized' => false]);
        $this->actingAs($this->makeUser('it-officer', [$unitB]))
            ->post(route('stock.receive'), ['unit_id' => $unitB->id, 'device_category_id' => $bag->id, 'quantity' => 2]);
        $stock = ItemStock::withoutGlobalScopes()->firstOrFail();

        $officerA = $this->makeUser('it-officer', [$unitA]);
        $this->actingAs($officerA)->get(route('stock.show', $stock))->assertNotFound();
        $this->actingAs($officerA)->get(route('stock.index'))->assertOk();
    }

    public function test_stock_list_groups_by_organization_and_ledger_shows_totals(): void
    {
        [$org, $unit] = $this->orgWithTwoUnits();
        $bag = DeviceCategory::factory()->create(['is_serialized' => false, 'name' => 'Laptop bag']);
        $manager = $this->makeUser('it-manager', [$unit]);
        $this->actingAs($manager)->post(route('stock.receive'), ['unit_id' => $unit->id, 'device_category_id' => $bag->id, 'quantity' => 12]);
        $stock = ItemStock::firstOrFail();
        $this->actingAs($manager)->post(route('stock.adjust', $stock), ['type' => 'write_off', 'quantity' => 2, 'remarks' => 'Torn']);

        $this->actingAs($manager)->get(route('stock.index'))->assertOk()
            ->assertSeeInOrder([$org->name, $unit->name, 'Laptop bag']);

        $this->actingAs($manager)->get(route('stock.show', $stock))->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['in'] === 12 && $t['out'] === 2)
            ->assertSee('Write-off');
    }
}
