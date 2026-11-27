<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * ISP supplies stock (Inventory): items, stock in, stock count and history.
 * Using supplies on a ticket happens on the ticket screen (TicketManager).
 */
class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $items = InventoryItem::query()->orderByDesc('is_active')->orderBy('category')->orderBy('name')->get();

        $monthStart = now()->startOfMonth();
        $usedThisMonth = InventoryMovement::query()
            ->whereIn('type', ['used', 'returned'])
            ->where('created_at', '>=', $monthStart)
            ->selectRaw('inventory_item_id, -SUM(quantity) AS used')
            ->groupBy('inventory_item_id')
            ->pluck('used', 'inventory_item_id');

        $lastMove = InventoryMovement::query()
            ->selectRaw('inventory_item_id, MAX(created_at) AS at')
            ->groupBy('inventory_item_id')
            ->pluck('at', 'inventory_item_id');

        $active = $items->where('is_active', true);
        $stats = [
            'items' => $active->count(),
            'low'   => $active->filter(fn ($i) => $i->isLow() && !$i->isOut())->count(),
            'out'   => $active->filter(fn ($i) => $i->isOut())->count(),
            'value' => $active->sum(fn ($i) => max(0, $i->stock) * (float) $i->unit_cost),
        ];

        $recent = InventoryMovement::with(['item', 'ticket', 'client', 'technician'])->orderByDesc('id')->limit(15)->get();

        return view('inventory.index', compact('items', 'usedThisMonth', 'lastMove', 'stats', 'recent'));
    }

    public function show(InventoryItem $item)
    {
        $item = InventoryItem::withTrashed()->findOrFail($item->id);
        $movements = InventoryMovement::with(['ticket', 'client', 'technician'])
            ->where('inventory_item_id', $item->id)->orderByDesc('id')->paginate(50);
        $returned = InventoryMovement::whereNotNull('reverses_id')
            ->whereIn('reverses_id', $movements->getCollection()->pluck('id'))->pluck('reverses_id')->flip();

        // stock-in rows that were also saved as an investment: movement id => investment
        $inIds = $movements->getCollection()->where('type', 'in')->pluck('id');
        $investments = $inIds->isEmpty() ? collect() : \App\Models\Investment::where(function ($q) use ($inIds) {
            foreach ($inIds as $id) {
                $q->orWhere('description', 'like', InventoryService::investmentMarker($id) . '%');
            }
        })->get()->keyBy(function ($inv) {
            return preg_match('/^\[inventory:(\d+)\]/', (string) $inv->description, $m) ? (int) $m[1] : 0;
        });

        return view('inventory.show', compact('item', 'movements', 'returned', 'investments'));
    }

    public function store(Request $request, InventoryService $inventory)
    {
        $data = $this->validated($request, null, 'create');
        $item = InventoryItem::create($data);

        $opening = (float) $request->input('opening_stock', 0);
        $investment = null;
        if ($opening > 0) {
            // stock bought earlier may already be in Investments, so this is only done when ticked
            $asInvestment = $request->boolean('add_investment') && ($data['unit_cost'] ?? 0) > 0;
            $m = $inventory->stockIn($item, $opening, $data['unit_cost'] ?? null, 'Opening stock', $asInvestment);
            $investment = $m->relationLoaded('investment') ? $m->investment : null;
        }

        return $this->back("{$item->name} added" . ($opening > 0 ? ' with ' . InventoryItem::qty($opening) . " {$item->unit} in stock" : '') . '.'
            . ($investment ? ' ৳' . number_format($investment->amount) . ' added to investments.' : ''));
    }

    public function update(Request $request, InventoryItem $item)
    {
        $item->fill($this->validated($request, $item, 'edit'))->save();

        return $this->back("{$item->name} saved.");
    }

    public function stockIn(Request $request, InventoryItem $item, InventoryService $inventory)
    {
        $data = $request->validateWithBag('in', [
            'quantity'  => 'required|numeric|min:0.01|max:1000000',
            'unit_cost' => 'nullable|numeric|min:0|max:10000000',
            'note'      => 'nullable|string|max:300',
            'form'      => 'nullable|string',
        ]);

        $cost = isset($data['unit_cost']) && $data['unit_cost'] !== '' ? (float) $data['unit_cost'] : null;
        $asInvestment = $request->boolean('add_investment');
        if ($asInvestment && !($cost > 0)) {
            $cost = $item->unit_cost > 0 ? (float) $item->unit_cost : null;
        }
        if ($asInvestment && !($cost > 0)) {
            return back()->withErrors(['unit_cost' => 'Type the price per unit to add this to investments (or untick it).'], 'in')->withInput();
        }

        $m = $inventory->stockIn($item, (float) $data['quantity'], $cost, $data['note'] ?? null, $asInvestment);

        return $this->back('Added ' . InventoryItem::qty($m->quantity) . " {$item->unit} of {$item->name}. Stock is now " . InventoryItem::qty($m->stock_after) . " {$item->unit}."
            . ($m->relationLoaded('investment') ? ' ৳' . number_format($m->investment->amount) . " added to investments ({$m->investment->type})." : ''));
    }

    public function adjust(Request $request, InventoryItem $item, InventoryService $inventory)
    {
        $data = $request->validateWithBag('count', [
            'counted' => 'required|numeric|min:0|max:1000000',
            'note'    => 'nullable|string|max:300',
            'form'    => 'nullable|string',
        ]);

        $m = $inventory->adjustTo($item, (float) $data['counted'], $data['note'] ?? null);

        return $this->back($m
            ? "{$item->name} corrected to " . InventoryItem::qty($m->stock_after) . " {$item->unit} (" . ($m->quantity > 0 ? '+' : '') . InventoryItem::qty($m->quantity) . ').'
            : "{$item->name} already shows that stock. Nothing changed.");
    }

    public function toggle(InventoryItem $item)
    {
        $item->forceFill(['is_active' => !$item->is_active])->save();

        return $this->back($item->is_active ? "{$item->name} is back in use." : "{$item->name} is hidden from the ticket supplies list.");
    }

    private function validated(Request $request, ?InventoryItem $item, string $bag): array
    {
        $data = $request->validateWithBag($bag, [
            'name'          => ['required', 'string', 'max:120', Rule::unique('inventory_items', 'name')->ignore($item->id ?? null)->whereNull('deleted_at')],
            'category'      => ['required', Rule::in(array_keys(InventoryItem::CATEGORIES))],
            'unit'          => ['required', Rule::in(array_keys(InventoryItem::UNITS))],
            'low_stock_at'  => 'nullable|numeric|min:0|max:1000000',
            'unit_cost'     => 'nullable|numeric|min:0|max:10000000',
            'sku'           => 'nullable|string|max:60',
            'note'          => 'nullable|string|max:500',
            'opening_stock' => $item ? 'prohibited' : 'nullable|numeric|min:0|max:1000000',
            'form'          => 'nullable|string',
        ], ['name.unique' => 'An item with this name already exists.']);

        unset($data['opening_stock'], $data['form']);
        foreach (['low_stock_at', 'unit_cost', 'sku', 'note'] as $k) {
            if (array_key_exists($k, $data) && $data[$k] === '') {
                $data[$k] = null;
            }
        }
        $data['name'] = trim($data['name']);

        return $data;
    }

    private function back(string $message)
    {
        return redirect()->route('inventory.index')->with('inventory_ok', $message);
    }
}
