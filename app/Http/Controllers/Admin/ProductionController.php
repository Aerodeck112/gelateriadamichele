<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Scope;
use App\Domain\Access\Audit;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Production\Models\ProductionOrder;
use App\Domain\Production\Models\RecipeVersion;
use App\Domain\Production\Services\ProductionService;
use App\Domain\Production\Services\RecipeService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductionController extends Controller
{
    public function __construct(private ProductionService $production, private StockService $stock, private RecipeService $recipes)
    {
    }

    public function index(Request $request)
    {
        $ids = Scope::warehouseIds($request->user(), 'productie.vede');

        return view('admin.production.index', [
            'orders' => ProductionOrder::with('item', 'warehouse')->whereIn('warehouse_id', $ids ?: [0])->orderByDesc('id')->paginate(30),
            'versions' => RecipeVersion::with('recipe.item.baseUnit')->where('status', 'activa')->get(),
            'warehouses' => Scope::warehouses($request->user(), 'productie.editeaza')->whereIn('type', ['laborator', 'depozit'])->get(),
        ]);
    }

    /** Fișă nouă din rețeta activă: propune loturile în ordinea expirării (FEFO). */
    public function store(Request $request)
    {
        $data = $request->validate([
            'recipe_version_id' => 'required|exists:recipe_versions,id', 'warehouse_id' => 'required|exists:warehouses,id',
            'planned_quantity' => 'required|numeric|gt:0', 'production_date' => 'required|date',
        ]);
        $version = RecipeVersion::with('recipe', 'ingredients.item')->findOrFail($data['recipe_version_id']);
        abort_unless($version->status === 'activa', 422);
        $warehouse = \App\Domain\Inventory\Models\Warehouse::find($data['warehouse_id']);
        Scope::authorize($request->user(), 'productie.editeaza', $warehouse);
        try {
            $order = DB::transaction(function () use ($data, $version, $request) {
                $order = ProductionOrder::create([
                    'number' => StockService::nextNumber('FP'), 'recipe_version_id' => $version->id, 'item_id' => $version->recipe->item_id,
                    'warehouse_id' => $data['warehouse_id'], 'operator_id' => $request->user()->id, 'production_date' => $data['production_date'],
                    'planned_quantity' => $data['planned_quantity'],
                ]);
                foreach ($this->recipes->scale($version, (string) $data['planned_quantity'])['linii'] as $i => $line) {
                    $ing = $version->ingredients[$i];
                    foreach ($this->stock->suggestFefo((int) $data['warehouse_id'], $ing->item_id, $line['cantitate_baza']) as $pick) {
                        $order->consumptions()->create(['item_id' => $ing->item_id, 'lot_id' => $pick['lot']->id, 'quantity' => $pick['quantity']]);
                    }
                }

                return $order;
            });
        } catch (StockException $e) {
            return back()->withInput()->withErrors(['_' => $e->getMessage()]);
        }
        Audit::log('productie.fisa.creata', $order, ['number' => $order->number]);

        return redirect()->route('admin.production.show', $order);
    }

    public function show(Request $request, ProductionOrder $order)
    {
        Scope::authorize($request->user(), 'productie.vede', $order->warehouse);
        $order->load('consumptions.lot', 'consumptions.item.baseUnit', 'item.baseUnit', 'lot', 'warehouse');

        return view('admin.production.show', [
            'order' => $order,
            'stock' => $order->status === 'ciorna' ? StockBalance::query()->join('lots', 'lots.id', '=', 'stock_balances.lot_id')->join('items', 'items.id', '=', 'stock_balances.item_id')
                ->where('stock_balances.warehouse_id', $order->warehouse_id)->where('stock_balances.quantity', '>', 0)->where('stock_balances.item_id', '<>', $order->item_id)
                ->orderBy('items.name')->orderByRaw('lots.expires_on IS NULL, lots.expires_on')
                ->get(['stock_balances.*', 'lots.code as lot_code', 'lots.expires_on', 'items.name as item_name']) : collect(),
            'trace' => $order->lot ? $this->production->traceBack($order->lot) : null,
            'forward' => $order->lot ? $this->production->traceForward($order->lot) : null,
        ]);
    }

    public function update(Request $request, ProductionOrder $order)
    {
        Scope::authorize($request->user(), 'productie.editeaza', $order->warehouse);
        abort_unless($order->status === 'ciorna', 422);
        if ($request->filled('remove')) {
            $order->consumptions()->whereKey($request->input('remove'))->delete();

            return back();
        }
        if ($request->filled('add_lot_id')) {
            $d = $request->validate(['add_lot_id' => 'exists:lots,id', 'add_quantity' => 'required|numeric|gt:0']);
            $lot = \App\Domain\Inventory\Models\Lot::find($d['add_lot_id']);
            $order->consumptions()->create(['item_id' => $lot->item_id, 'lot_id' => $lot->id, 'quantity' => $d['add_quantity']]);

            return back();
        }
        $order->update($request->validate([
            'actual_quantity' => 'required|numeric|gt:0', 'loss_quantity' => 'nullable|numeric|min:0',
            'lot_code' => 'nullable|string|max:60', 'expires_on' => 'nullable|date',
        ]));

        return back()->with('status', 'Fișă salvată.');
    }

    public function confirm(Request $request, ProductionOrder $order)
    {
        Scope::authorize($request->user(), 'productie.confirma', $order->warehouse);
        try {
            $this->production->confirm($order, $request->user()->id);
        } catch (StockException $e) {
            return back()->withErrors(['_' => $e->getMessage()]);
        }
        Audit::log('productie.fisa.confirmata', $order, ['number' => $order->number]);

        return back()->with('status', 'Fișă validată: ingredientele au fost scăzute și produsul finit a fost încărcat.');
    }

    public function reverse(Request $request, ProductionOrder $order)
    {
        Scope::authorize($request->user(), 'stoc.storneaza', $order->warehouse);
        $reason = $request->validate(['reason' => 'required|string|min:3|max:255'])['reason'];
        try {
            $this->production->reverse($order, $reason, $request->user()->id);
        } catch (StockException $e) {
            return back()->withErrors(['_' => $e->getMessage()]);
        }
        Audit::log('productie.fisa.stornata', $order, ['number' => $order->number, 'reason' => $reason]);

        return back()->with('status', 'Fișă stornată.');
    }
}
