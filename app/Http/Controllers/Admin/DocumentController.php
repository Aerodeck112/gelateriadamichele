<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Scope;
use App\Domain\Access\Audit;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Lot;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Models\Supplier;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Inventory\Services\StockService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DocumentController extends Controller
{
    public const TYPES = [
        'receptie' => ['Recepție', 'REC'], 'consum' => ['Bon de consum', 'CON'], 'transfer' => ['Transfer', 'TRF'], 'inventar' => ['Inventar', 'INV'],
        'pierdere' => ['Pierdere', 'PRD-P'], 'retur' => ['Retur la furnizor', 'RET'],
    ];
    public const ALL_TYPES = self::TYPES + ['productie' => ['Producție', 'PRD'], 'vanzare' => ['Vânzare', 'VNZ'], 'storno' => ['Stornare', 'STO']];

    public function __construct(private StockService $stock)
    {
    }

    public function index(Request $request)
    {
        $ids = Scope::warehouseIds($request->user(), 'stoc.vede');
        $docs = StockDocument::with('warehouse', 'destWarehouse')
            ->where(fn ($q) => $q->whereIn('warehouse_id', $ids)->orWhereIn('dest_warehouse_id', $ids))
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('warehouse'), fn ($q, $v) => $q->where(fn ($w) => $w->where('warehouse_id', $v)->orWhere('dest_warehouse_id', $v)))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('doc_date', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('doc_date', '<=', $v))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.documents.index', ['docs' => $docs, 'warehouses' => Scope::warehouses($request->user(), 'stoc.vede')->get()]);
    }

    public function create(Request $request)
    {
        $type = $request->query('type');
        abort_unless(isset(self::TYPES[$type]), 404);
        $user = $request->user();
        $ids = Scope::warehouseIds($user, 'stoc.editeaza');

        return view('admin.documents.create', [
            'type' => $type, 'label' => self::TYPES[$type][0],
            'warehouses' => Warehouse::whereIn('id', $ids)->where('active', true)->orderBy('code')->get(),
            'allWarehouses' => Warehouse::where('active', true)->orderBy('code')->get(),
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(),
            'items' => Item::where('active', true)->orderBy('name')->get(), 'units' => Unit::orderBy('code')->get(),
            'stock' => StockBalance::query()->join('lots', 'lots.id', '=', 'stock_balances.lot_id')->join('items', 'items.id', '=', 'stock_balances.item_id')
                ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')->whereIn('stock_balances.warehouse_id', $ids)
                ->where('stock_balances.quantity', '>', 0)->orderBy('items.name')->orderByRaw('lots.expires_on IS NULL, lots.expires_on')
                ->get(['stock_balances.*', 'lots.code as lot_code', 'lots.expires_on', 'items.name as item_name', 'warehouses.code as wh_code']),
        ]);
    }

    public function store(Request $request)
    {
        $type = $request->input('type');
        abort_unless(isset(self::TYPES[$type]), 404);
        $isIn = $type === 'receptie';
        $data = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id', 'doc_date' => 'required|date', 'reason' => 'nullable|string|max:255',
            'dest_warehouse_id' => $type === 'transfer' ? 'required|different:warehouse_id|exists:warehouses,id' : 'nullable',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'lines' => 'required|array|min:1',
            'lines.*.quantity' => 'required|numeric|'.($type === 'inventar' ? 'min:0' : 'gt:0'),
            'lines.*.item_id' => $isIn ? 'required|exists:items,id' : 'nullable',
            'lines.*.unit_id' => $isIn ? 'required|exists:units,id' : 'nullable',
            'lines.*.unit_cost' => $isIn ? 'required|numeric|min:0' : 'nullable',
            'lines.*.lot_code' => $isIn ? 'required|string|max:60' : 'nullable',
            'lines.*.expires_on' => 'nullable|date',
            'lines.*.lot_id' => $isIn ? 'nullable' : 'required|exists:lots,id',
        ], [], ['lines' => 'linii', 'lines.*.quantity' => 'cantitate', 'lines.*.lot_id' => 'lot', 'lines.*.lot_code' => 'cod lot', 'lines.*.unit_cost' => 'cost unitar']);
        $warehouse = Warehouse::find($data['warehouse_id']);
        Scope::authorize($request->user(), 'stoc.editeaza', $warehouse);

        try {
            $doc = DB::transaction(function () use ($data, $type, $isIn, $request) {
                $doc = StockDocument::create([
                    'type' => $type, 'number' => StockService::nextNumber(self::TYPES[$type][1]), 'warehouse_id' => $data['warehouse_id'],
                    'dest_warehouse_id' => $data['dest_warehouse_id'] ?? null, 'supplier_id' => $data['supplier_id'] ?? null,
                    'doc_date' => $data['doc_date'], 'reason' => $data['reason'] ?? null, 'created_by' => $request->user()->id,
                ]);
                foreach ($data['lines'] as $l) {
                    if ($isIn) {
                        $item = Item::findOrFail($l['item_id']);
                        $base = $this->stock->toBase($item, (int) $l['unit_id'], (string) $l['quantity']);
                        // costul se introduce pe unitatea liniei și se păstrează pe unitatea de bază
                        $factor = \App\Support\Dec::div($base, (string) $l['quantity']);
                        $doc->lines()->create([
                            'item_id' => $item->id, 'unit_id' => $l['unit_id'], 'quantity' => $l['quantity'], 'base_quantity' => $base,
                            'unit_cost' => \App\Support\Dec::div((string) $l['unit_cost'], $factor), 'lot_code' => $l['lot_code'], 'expires_on' => $l['expires_on'] ?? null,
                        ]);
                    } else {
                        $lot = Lot::with('item')->findOrFail($l['lot_id']);
                        $doc->lines()->create([
                            'item_id' => $lot->item_id, 'lot_id' => $lot->id, 'unit_id' => $lot->item->base_unit_id,
                            'quantity' => $l['quantity'], 'base_quantity' => $l['quantity'],
                        ]);
                    }
                }

                return $doc;
            });
        } catch (StockException $e) {
            return back()->withInput()->withErrors(['_' => $e->getMessage()]);
        }
        Audit::log('document.creat', $doc, ['number' => $doc->number, 'type' => $type], $warehouse->location_id);

        return redirect()->route('admin.documents.show', $doc)->with('status', 'Document salvat ca ciornă. Verificați și confirmați.');
    }

    public function show(Request $request, StockDocument $document)
    {
        $this->authorizeView($request, $document);
        $document->load('lines.item', 'lines.lot', 'lines.unit', 'warehouse', 'destWarehouse', 'movements.lot.item', 'reversal');

        return view('admin.documents.show', ['doc' => $document, 'types' => self::ALL_TYPES]);
    }

    public function confirm(Request $request, StockDocument $document)
    {
        Scope::authorize($request->user(), 'stoc.confirma', $document->warehouse);

        return $this->run($document, fn () => $this->stock->confirm($document, $request->user()->id), 'document.confirmat', 'Document confirmat.');
    }

    public function receive(Request $request, StockDocument $document)
    {
        Scope::authorize($request->user(), 'stoc.confirma', $document->destWarehouse);

        return $this->run($document, fn () => $this->stock->receiveTransfer($document, $request->user()->id), 'transfer.receptionat', 'Transfer recepționat.');
    }

    public function reverse(Request $request, StockDocument $document)
    {
        Scope::authorize($request->user(), 'stoc.storneaza', $document->warehouse);
        abort_if(in_array($document->type, ['productie', 'vanzare', 'storno'], true), 422, 'Acest document se stornează din modulul său.');
        $reason = $request->validate(['reason' => 'required|string|min:3|max:255'])['reason'];

        return $this->run($document, fn () => $this->stock->reverse($document, $reason, $request->user()->id), 'document.stornat', 'Document stornat.', ['reason' => $reason]);
    }

    public function destroy(Request $request, StockDocument $document)
    {
        Scope::authorize($request->user(), 'stoc.editeaza', $document->warehouse);
        abort_unless($document->status === 'ciorna', 422, 'Doar ciornele pot fi șterse.');
        $document->delete();
        Audit::log('document.sters', $document, ['number' => $document->number]);

        return redirect()->route('admin.documents.index')->with('status', 'Ciornă ștearsă.');
    }

    private function run(StockDocument $doc, callable $action, string $audit, string $message, array $extra = [])
    {
        try {
            $action();
        } catch (StockException $e) {
            return back()->withErrors(['_' => $e->getMessage()]);
        }
        Audit::log($audit, $doc, ['number' => $doc->number] + $extra, $doc->warehouse->location_id);

        return redirect()->route('admin.documents.show', $doc)->with('status', $message);
    }

    private function authorizeView(Request $request, StockDocument $doc): void
    {
        $u = $request->user();
        $ok = $u->allows('stoc.vede', $doc->warehouse->location_id, requireGlobal: true)
            || ($doc->destWarehouse && $u->allows('stoc.vede', $doc->destWarehouse->location_id, requireGlobal: true));
        abort_unless($ok, 403);
    }
}
