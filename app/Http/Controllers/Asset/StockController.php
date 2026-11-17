<?php

namespace App\Http\Controllers\Asset;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\DeviceCategory;
use App\Models\ItemStock;
use App\Models\Unit;
use App\Services\Asset\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ItemStock::class);

        $filters = $request->validate(['unit' => ['nullable', 'integer'], 'low' => ['nullable', 'boolean']]);
        $user = $request->user();

        $stocks = ItemStock::query() // unit-scoped
            ->with(['category', 'unit.organization'])
            ->when($filters['unit'] ?? null, fn ($q, $id) => $q->where('unit_id', $id))
            ->when($filters['low'] ?? false, fn ($q) => $q->whereColumn('quantity_on_hand', '<=', 'reorder_level'))
            ->join('device_categories', 'device_categories.id', '=', 'item_stocks.device_category_id')
            ->orderBy('item_stocks.unit_id')->orderBy('device_categories.sort_order')
            ->select('item_stocks.*')
            ->get();

        return view('assets.stock.index', [
            'stocks' => $stocks // organization → unit → items
                ->groupBy(fn ($s) => $s->unit->organization->name)
                ->sortKeys()
                ->map(fn ($org) => $org->groupBy(fn ($s) => $s->unit->name)),
            'filters' => $filters,
            'units' => Unit::visibleTo($user)->active()->orderBy('name')->get(['id', 'name']),
            'categories' => DeviceCategory::active()->where('is_serialized', false)->ordered()->pluck('name', 'id'),
            'lowCount' => $stocks->filter(fn ($s) => $s->reorder_level > 0 && $s->quantity_on_hand <= $s->reorder_level)->count(),
        ]);
    }

    public function show(Request $request, ItemStock $stock): View
    {
        $this->authorize('view', $stock);

        return view('assets.stock.show', [
            'stock' => $stock->load(['category', 'unit.organization']),
            'movements' => $stock->movements()->with(['performer', 'reference'])->latest('id')->paginate($this->perPage($request, 20))->withQueryString(),
            'totals' => [
                'in' => (int) $stock->movements()->where('quantity_change', '>', 0)->sum('quantity_change'),
                'out' => (int) -$stock->movements()->where('quantity_change', '<', 0)->sum('quantity_change'),
                'last' => $stock->movements()->latest('id')->value('created_at'),
            ],
            'adjustTypes' => collect([StockMovementType::AdjustIn, StockMovementType::AdjustOut, StockMovementType::WriteOff])
                ->mapWithKeys(fn ($t) => [$t->value => $t->label()]),
        ]);
    }

    public function receive(Request $request): RedirectResponse
    {
        $this->authorize('receive', ItemStock::class);

        $data = $request->validate([
            'unit_id' => ['required', 'integer'],
            'device_category_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $unit = Unit::visibleTo($request->user())->active()->findOrFail($data['unit_id']);
        $category = DeviceCategory::active()->findOrFail($data['device_category_id']);

        $movement = $this->stock->receive($request->user(), $unit, $category, (int) $data['quantity'], $data['remarks'] ?? null);

        return redirect()->route('stock.show', $movement->item_stock_id)
            ->with('success', "Received {$data['quantity']} × {$category->name} into {$unit->name}.");
    }

    public function adjust(Request $request, ItemStock $stock): RedirectResponse
    {
        $this->authorize('adjust', $stock);

        $data = $request->validate([
            'type' => ['required', Rule::in([StockMovementType::AdjustIn->value, StockMovementType::AdjustOut->value, StockMovementType::WriteOff->value])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'remarks' => ['required', 'string', 'max:255'],
        ]);

        $this->stock->adjust($request->user(), $stock, StockMovementType::from($data['type']), (int) $data['quantity'], $data['remarks']);

        return back()->with('success', 'Stock adjusted.');
    }

    public function reorderLevel(Request $request, ItemStock $stock): RedirectResponse
    {
        $this->authorize('adjust', $stock);

        $data = $request->validate(['reorder_level' => ['required', 'integer', 'min:0', 'max:100000']]);
        $stock->update($data);

        return back()->with('success', 'Reorder level saved.');
    }
}
