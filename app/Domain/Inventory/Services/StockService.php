<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Lot;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Models\StockMovement;
use App\Support\Dec;
use Illuminate\Support\Facades\DB;

/**
 * Stocul provine exclusiv din registrul mișcărilor (stock_movements).
 * stock_balances este un sold derivat, blocat rând cu rând la confirmare, pentru siguranță la concurență.
 * Metoda de cost: identificare specifică pe lot (fiecare lot își păstrează costul unitar de intrare).
 */
class StockService
{
    public const OUT_TYPES = ['consum', 'pierdere', 'retur', 'vanzare'];

    public static function nextNumber(string $prefix): string
    {
        return DB::transaction(function () use ($prefix) {
            DB::table('document_sequences')->insertOrIgnore(['prefix' => $prefix, 'last' => 0]);
            $last = DB::table('document_sequences')->where('prefix', $prefix)->lockForUpdate()->value('last') + 1;
            DB::table('document_sequences')->where('prefix', $prefix)->update(['last' => $last]);

            return sprintf('%s-%06d', $prefix, $last);
        });
    }

    /** Conversie în unitatea de bază. Fără coeficient explicit validat, conversia este refuzată. */
    public function toBase(Item $item, int $unitId, string $quantity): string
    {
        if ($unitId === (int) $item->base_unit_id) {
            return Dec::qty($quantity);
        }
        $factor = $item->conversions()->where('unit_id', $unitId)->value('factor');
        if ($factor === null) {
            throw new StockException("Nu există coeficient de conversie validat pentru articolul „{$item->name}”.");
        }

        return Dec::mul($quantity, $factor);
    }

    /** Confirmare tranzacțională și idempotentă: a doua confirmare nu mai produce mișcări. */
    public function confirm(StockDocument $document, ?int $userId = null): StockDocument
    {
        return DB::transaction(function () use ($document, $userId) {
            $doc = StockDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($doc->status === 'confirmat') {
                return $doc;
            }
            if ($doc->status !== 'ciorna') {
                throw new StockException("Documentul {$doc->number} nu mai poate fi confirmat (stare: {$doc->status}).");
            }
            $lines = $doc->lines()->with('item')->get();
            if ($lines->isEmpty()) {
                throw new StockException('Documentul nu are linii.');
            }

            $movements = [];
            foreach ($lines as $line) {
                $qty = Dec::qty($line->base_quantity);
                if ($doc->type !== 'inventar' && Dec::cmp($qty, 0) <= 0) {
                    throw new StockException('Cantitatea trebuie să fie pozitivă.');
                }
                switch (true) {
                    case $doc->type === 'receptie':
                        if (! $line->lot_code || $line->unit_cost === null) {
                            throw new StockException('Recepția necesită cod de lot și cost unitar pe fiecare linie.');
                        }
                        $lot = Lot::firstOrCreate(
                            ['item_id' => $line->item_id, 'code' => $line->lot_code],
                            ['expires_on' => $line->expires_on, 'unit_cost' => Dec::qty($line->unit_cost), 'supplier_id' => $doc->supplier_id]
                        );
                        if (Dec::cmp($lot->unit_cost, $line->unit_cost) !== 0) {
                            throw new StockException("Lotul {$lot->code} există deja cu alt cost unitar. Folosiți un cod de lot nou.");
                        }
                        $line->update(['lot_id' => $lot->id]);
                        $movements[] = [$doc->warehouse_id, $line->item_id, $lot->id, $qty, 'receptie'];
                        break;
                    case in_array($doc->type, self::OUT_TYPES, true):
                        $movements[] = [$doc->warehouse_id, $line->item_id, $this->requireLot($line), Dec::neg($qty), $doc->type];
                        break;
                    case $doc->type === 'transfer':
                        if (! $doc->dest_warehouse_id || $doc->dest_warehouse_id === $doc->warehouse_id) {
                            throw new StockException('Transferul necesită o gestiune de destinație diferită.');
                        }
                        $movements[] = [$doc->warehouse_id, $line->item_id, $this->requireLot($line), Dec::neg($qty), 'transfer_expediere'];
                        break;
                    case $doc->type === 'inventar':
                        // base_quantity = cantitatea numărată; mișcarea este diferența față de sold.
                        $lotId = $this->requireLot($line);
                        $diff = Dec::sub($qty, $this->balance($doc->warehouse_id, $line->item_id, $lotId));
                        if (! Dec::isZero($diff)) {
                            $movements[] = [$doc->warehouse_id, $line->item_id, $lotId, $diff, 'inventar_diferenta'];
                        }
                        break;
                    default:
                        throw new StockException("Tipul de document „{$doc->type}” nu se confirmă direct.");
                }
            }

            $this->applyMovements($doc, $movements);
            $doc->update([
                'status' => 'confirmat',
                'transfer_state' => $doc->type === 'transfer' ? 'expediat' : null,
                'confirmed_by' => $userId,
                'confirmed_at' => now(),
            ]);

            return $doc;
        }, 5);
    }

    /** Recepția transferului: încarcă destinația o singură dată. */
    public function receiveTransfer(StockDocument $document, ?int $userId = null): StockDocument
    {
        return DB::transaction(function () use ($document) {
            $doc = StockDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($doc->type !== 'transfer' || $doc->status !== 'confirmat') {
                throw new StockException('Doar un transfer expediat poate fi recepționat.');
            }
            if ($doc->transfer_state === 'receptionat') {
                return $doc;
            }
            $movements = [];
            foreach ($doc->lines as $line) {
                $movements[] = [$doc->dest_warehouse_id, $line->item_id, $line->lot_id, Dec::qty($line->base_quantity), 'transfer_receptie'];
            }
            $this->applyMovements($doc, $movements);
            $doc->update(['transfer_state' => 'receptionat', 'received_at' => now()]);

            return $doc;
        }, 5);
    }

    /** Stornare cu motiv: document nou cu mișcări inverse; originalul rămâne în registru. */
    public function reverse(StockDocument $document, string $reason, ?int $userId = null): StockDocument
    {
        if (trim($reason) === '') {
            throw new StockException('Stornarea necesită un motiv.');
        }

        return DB::transaction(function () use ($document, $reason, $userId) {
            $doc = StockDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($doc->status === 'stornat') {
                return $doc->reversal;
            }
            if ($doc->status !== 'confirmat') {
                throw new StockException('Doar documentele confirmate pot fi stornate.');
            }
            $storno = StockDocument::create([
                'type' => 'storno', 'number' => self::nextNumber('STO'), 'status' => 'ciorna',
                'warehouse_id' => $doc->warehouse_id, 'dest_warehouse_id' => $doc->dest_warehouse_id,
                'doc_date' => today(), 'reason' => $reason, 'reverses_id' => $doc->id, 'created_by' => $userId,
            ]);
            $movements = $doc->movements()->get()
                ->map(fn (StockMovement $m) => [$m->warehouse_id, $m->item_id, $m->lot_id, Dec::neg($m->quantity), 'storno'])->all();
            $this->applyMovements($storno, $movements);
            $storno->update(['status' => 'confirmat', 'confirmed_by' => $userId, 'confirmed_at' => now()]);
            $doc->update(['status' => 'stornat']);

            return $storno;
        }, 5);
    }

    /**
     * Aplică mișcările sub blocare de rând, în ordine deterministă (evită interblocările).
     *
     * @param  array<int, array{0:int,1:int,2:int,3:string,4:string}>  $movements  [gestiune, articol, lot, cantitate cu semn, fel]
     */
    public function applyMovements(StockDocument $doc, array $movements, bool $allowNegative = false): void
    {
        usort($movements, fn ($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        $costs = Lot::whereIn('id', array_unique(array_column($movements, 2)))->pluck('unit_cost', 'id');

        foreach ($movements as [$warehouseId, $itemId, $lotId, $qty, $kind]) {
            $key = ['warehouse_id' => $warehouseId, 'item_id' => $itemId, 'lot_id' => $lotId];
            DB::table('stock_balances')->insertOrIgnore($key + ['quantity' => 0]);
            $balance = StockBalance::where($key)->lockForUpdate()->firstOrFail();
            $new = Dec::add($balance->quantity, $qty);
            if (! $allowNegative && Dec::cmp($new, 0) < 0) {
                $item = Item::find($itemId);
                throw new StockException("Stoc insuficient pentru „{$item?->name}”: disponibil {$balance->quantity}, necesar ".Dec::neg($qty).'.');
            }
            $balance->update(['quantity' => $new]);
            $cost = Dec::qty($costs[$lotId] ?? 0);
            StockMovement::create($key + [
                'stock_document_id' => $doc->id, 'quantity' => $qty, 'unit_cost' => $cost,
                'value' => Dec::money(Dec::of($qty)->multipliedBy(Dec::of($cost))), 'kind' => $kind, 'moved_at' => now(),
            ]);
        }
    }

    public function balance(int $warehouseId, int $itemId, ?int $lotId = null): string
    {
        return Dec::qty(StockBalance::where('warehouse_id', $warehouseId)->where('item_id', $itemId)
            ->when($lotId, fn ($q) => $q->where('lot_id', $lotId))->sum('quantity'));
    }

    /** Soldul calculat direct din registru (pentru verificare și reconstrucție). */
    public function ledgerBalance(int $warehouseId, int $itemId, ?int $lotId = null): string
    {
        return Dec::qty(StockMovement::where('warehouse_id', $warehouseId)->where('item_id', $itemId)
            ->when($lotId, fn ($q) => $q->where('lot_id', $lotId))->sum('quantity'));
    }

    /**
     * Propunere de consum în ordinea expirării (FEFO); loturile fără termen vin ultimele.
     *
     * @return array<int, array{lot: Lot, quantity: string}>
     */
    public function suggestFefo(int $warehouseId, int $itemId, string $quantity): array
    {
        $rows = StockBalance::query()->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->where('stock_balances.warehouse_id', $warehouseId)->where('stock_balances.item_id', $itemId)
            ->where('stock_balances.quantity', '>', 0)
            ->orderByRaw('lots.expires_on IS NULL, lots.expires_on, lots.id')
            ->get(['stock_balances.lot_id', 'stock_balances.quantity']);
        $left = Dec::qty($quantity);
        $out = [];
        foreach ($rows as $row) {
            if (Dec::cmp($left, 0) <= 0) {
                break;
            }
            $take = Dec::cmp($row->quantity, $left) >= 0 ? $left : Dec::qty($row->quantity);
            $out[] = ['lot' => Lot::find($row->lot_id), 'quantity' => $take];
            $left = Dec::sub($left, $take);
        }
        if (Dec::cmp($left, 0) > 0) {
            throw new StockException('Stoc insuficient pentru cantitatea cerută (lipsă '.$left.').');
        }

        return $out;
    }

    /** Reconstruiește soldurile din registru. */
    public function rebuildBalances(): void
    {
        DB::transaction(function () {
            DB::table('stock_balances')->lockForUpdate()->get();
            DB::table('stock_balances')->delete();
            DB::statement('INSERT INTO stock_balances (warehouse_id, item_id, lot_id, quantity)
                SELECT warehouse_id, item_id, lot_id, SUM(quantity) FROM stock_movements GROUP BY warehouse_id, item_id, lot_id');
        });
    }

    private function requireLot($line): int
    {
        if (! $line->lot_id) {
            throw new StockException("Linia pentru „{$line->item->name}” nu are lot selectat.");
        }

        return (int) $line->lot_id;
    }
}
