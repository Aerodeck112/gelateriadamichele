<?php

namespace App\Domain\Production\Services;

use App\Domain\Inventory\Models\Lot;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Production\Models\ProductionOrder;
use App\Support\Dec;
use Illuminate\Support\Facades\DB;

class ProductionService
{
    public function __construct(private StockService $stock)
    {
    }

    /**
     * Validarea fișei: scade loturile consumate și încarcă produsul finit o singură dată.
     * Costul lotului rezultat = suma costurilor loturilor consumate / cantitatea reală obținută
     * (doar materiale; alte costuri nu sunt incluse și sunt raportate separat ca estimări).
     */
    public function confirm(ProductionOrder $order, ?int $userId = null): ProductionOrder
    {
        return DB::transaction(function () use ($order, $userId) {
            $o = ProductionOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($o->status === 'confirmat') {
                return $o;
            }
            if ($o->status !== 'ciorna') {
                throw new StockException('Fișa de producție nu mai poate fi confirmată.');
            }
            if ($o->actual_quantity === null || Dec::cmp($o->actual_quantity, 0) <= 0) {
                throw new StockException('Introduceți cantitatea reală obținută.');
            }
            $consumptions = $o->consumptions()->with('lot')->get();
            if ($consumptions->isEmpty()) {
                throw new StockException('Fișa nu are loturi consumate.');
            }

            $total = Dec::of(0);
            $movements = [];
            foreach ($consumptions as $c) {
                $c->update(['unit_cost' => $c->lot->unit_cost]);
                $total = $total->plus(Dec::of($c->quantity)->multipliedBy(Dec::of($c->lot->unit_cost)));
                $movements[] = [$o->warehouse_id, $c->item_id, $c->lot_id, Dec::neg($c->quantity), 'productie_consum'];
            }
            $unitCost = Dec::div($total, $o->actual_quantity);
            $code = $o->lot_code ?: 'P'.$o->production_date->format('ymd').'-'.$o->id;
            if (Lot::where('item_id', $o->item_id)->where('code', $code)->exists()) {
                throw new StockException("Lotul {$code} există deja pentru acest produs.");
            }
            $lot = Lot::create([
                'item_id' => $o->item_id, 'code' => $code, 'expires_on' => $o->expires_on,
                'unit_cost' => $unitCost, 'production_order_id' => $o->id,
            ]);
            $movements[] = [$o->warehouse_id, $o->item_id, $lot->id, Dec::qty($o->actual_quantity), 'productie_rezultat'];

            $doc = StockDocument::create([
                'type' => 'productie', 'number' => StockService::nextNumber('PRD'), 'status' => 'ciorna',
                'warehouse_id' => $o->warehouse_id, 'doc_date' => $o->production_date,
                'idempotency_key' => 'productie-'.$o->id, 'created_by' => $userId,
            ]);
            $this->stock->applyMovements($doc, $movements);
            $doc->update(['status' => 'confirmat', 'confirmed_by' => $userId, 'confirmed_at' => now()]);

            $o->update([
                'status' => 'confirmat', 'lot_id' => $lot->id, 'lot_code' => $code, 'stock_document_id' => $doc->id,
                'total_cost' => Dec::money($total), 'unit_cost' => $unitCost,
            ]);

            return $o;
        }, 5);
    }

    public function reverse(ProductionOrder $order, string $reason, ?int $userId = null): ProductionOrder
    {
        $this->stock->reverse(StockDocument::findOrFail($order->stock_document_id), $reason, $userId);
        $order->update(['status' => 'stornat']);

        return $order;
    }

    /** Trasabilitate înapoi: din ce loturi provine un lot de produs. */
    public function traceBack(Lot $lot): array
    {
        $order = $lot->production_order_id ? ProductionOrder::with('consumptions.lot.item')->find($lot->production_order_id) : null;

        return [
            'lot' => $lot->code,
            'fisa' => $order?->number,
            'ingrediente' => $order ? $order->consumptions->map(fn ($c) => [
                'articol' => $c->lot->item->name, 'cantitate' => $c->quantity, 'sursa' => $this->traceBack($c->lot),
            ])->all() : [],
        ];
    }

    /** Trasabilitate înainte: în ce loturi de produs și în ce gestiuni a ajuns un lot. */
    public function traceForward(Lot $lot): array
    {
        $orders = ProductionOrder::where('status', 'confirmat')
            ->whereHas('consumptions', fn ($q) => $q->where('lot_id', $lot->id))->with('lot')->get();

        return [
            'lot' => $lot->code,
            'miscari' => DB::table('stock_movements')->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
                ->where('lot_id', $lot->id)->groupBy('warehouses.code', 'kind')
                ->selectRaw('warehouses.code as gestiune, kind as fel, SUM(quantity) as cantitate')->get()->map(fn ($r) => (array) $r)->all(),
            'produse' => $orders->filter(fn ($o) => $o->lot)->map(fn ($o) => ['fisa' => $o->number] + $this->traceForward($o->lot))->values()->all(),
        ];
    }
}
