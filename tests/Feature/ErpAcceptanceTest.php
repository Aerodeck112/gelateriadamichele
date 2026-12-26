<?php

namespace Tests\Feature;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Lot;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Locations\Models\Location;
use App\Domain\Production\Models\ProductionOrder;
use App\Domain\Production\Services\ProductionService;
use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\PluMapping;
use App\Domain\Sales\Models\SalesLine;
use App\Domain\Sales\Models\ZReport;
use App\Domain\Sales\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Scenariul obligatoriu din §7: lot fictiv de 10 kg la 20 lei/kg. Date sintetice. */
class ErpAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;
    private Unit $kg;
    private Warehouse $lab;
    private Warehouse $shop;
    private Item $raw;
    private Item $gelato;
    private Lot $rawLot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->kg = Unit::create(['code' => 'kg', 'name' => 'kilogram', 'dimension' => 'masa']);
        $location = Location::create(['slug' => 'test-loc', 'name' => 'Locație test']);
        $this->lab = Warehouse::create(['code' => 'LAB', 'name' => 'Laborator', 'type' => 'laborator']);
        $this->shop = Warehouse::create(['code' => 'LOC1', 'name' => 'Gestiune locație', 'type' => 'vanzare', 'location_id' => $location->id]);
        $this->raw = Item::create(['sku' => 'MP-TEST', 'name' => 'Materie primă test', 'type' => 'materie_prima', 'base_unit_id' => $this->kg->id]);
        $this->gelato = Item::create(['sku' => 'PF-TEST', 'name' => 'Gelato test', 'type' => 'produs_finit', 'base_unit_id' => $this->kg->id]);

        $rec = $this->doc('receptie', $this->lab);
        $rec->lines()->create(['item_id' => $this->raw->id, 'unit_id' => $this->kg->id, 'quantity' => 10, 'base_quantity' => 10, 'unit_cost' => 20, 'lot_code' => 'L-TEST-1', 'expires_on' => '2027-06-30']);
        $this->stock->confirm($rec);
        $this->rawLot = Lot::where('code', 'L-TEST-1')->firstOrFail();
    }

    private function doc(string $type, Warehouse $w, array $extra = []): StockDocument
    {
        return StockDocument::create(['type' => $type, 'number' => StockService::nextNumber('T'), 'warehouse_id' => $w->id, 'doc_date' => today()] + $extra);
    }

    private function produce(): ProductionOrder
    {
        $order = ProductionOrder::create([
            'number' => StockService::nextNumber('FP'), 'item_id' => $this->gelato->id, 'warehouse_id' => $this->lab->id,
            'production_date' => today(), 'planned_quantity' => 4, 'actual_quantity' => '3.8', 'loss_quantity' => '0.2', 'lot_code' => 'PF-LOT-1',
        ]);
        $order->consumptions()->create(['item_id' => $this->raw->id, 'lot_id' => $this->rawLot->id, 'quantity' => 4]);

        return app(ProductionService::class)->confirm($order);
    }

    public function test_full_scenario_production_transfer_sales_and_reimport(): void
    {
        $order = $this->produce();
        $this->assertSame('6.000000', $this->stock->balance($this->lab->id, $this->raw->id));
        $this->assertSame('80.00', $order->total_cost);
        $this->assertSame('21.052632', $order->unit_cost);
        $this->assertSame('3.800000', $this->stock->balance($this->lab->id, $this->gelato->id));

        // Confirmarea repetată nu dublează nimic.
        app(ProductionService::class)->confirm($order->fresh());
        $this->assertSame('6.000000', $this->stock->balance($this->lab->id, $this->raw->id));
        $this->assertSame('3.800000', $this->stock->balance($this->lab->id, $this->gelato->id));

        // Transfer 2 kg: expediere, apoi recepție.
        $tr = $this->doc('transfer', $this->lab, ['dest_warehouse_id' => $this->shop->id]);
        $tr->lines()->create(['item_id' => $this->gelato->id, 'lot_id' => $order->lot_id, 'unit_id' => $this->kg->id, 'quantity' => 2, 'base_quantity' => 2]);
        $this->stock->confirm($tr);
        $this->assertSame('1.800000', $this->stock->balance($this->lab->id, $this->gelato->id));
        $this->assertSame('0.000000', $this->stock->balance($this->shop->id, $this->gelato->id));
        $this->stock->receiveTransfer($tr);
        $this->stock->receiveTransfer($tr->fresh()); // repetare
        $this->assertSame('2.000000', $this->stock->balance($this->shop->id, $this->gelato->id));

        // Vânzare detaliată: 5 porții de 100 g.
        $register = CashRegister::create(['location_id' => $this->shop->location_id, 'warehouse_id' => $this->shop->id, 'serial' => 'TEST-0001', 'mode' => 'import']);
        PluMapping::create(['cash_register_id' => $register->id, 'plu' => '101', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => '0.1']);
        $csv = "Data,Bon,Linie,PLU,Cant,Valoare\n2027-01-15,B100,1,101,2,24.00\n2027-01-15,B100,2,101,1,12.00\n2027-01-15,B101,1,101,2,24.00\n";
        $map = ['fiscal_date' => 'Data', 'receipt_no' => 'Bon', 'line_no' => 'Linie', 'plu' => 'PLU', 'quantity' => 'Cant', 'amount' => 'Valoare'];
        $sales = app(SalesService::class);
        $this->assertSame(3, $sales->preview($register, $csv, $map)['new']);
        $import = $sales->confirm($register, $csv, $map);
        $this->assertSame(3, $import->lines_new);
        $this->assertSame('1.800000', $this->stock->balance($this->lab->id, $this->gelato->id));
        $this->assertSame('1.500000', $this->stock->balance($this->shop->id, $this->gelato->id));

        // Reimport: nicio linie nouă, nicio descărcare nouă.
        $again = $sales->confirm($register, $csv, $map);
        $this->assertSame(0, $again->lines_new);
        $this->assertSame(3, $again->lines_duplicate);
        $this->assertNull($again->stock_document_id);
        $this->assertSame(3, SalesLine::count());
        $this->assertSame('1.500000', $this->stock->balance($this->shop->id, $this->gelato->id));

        // Raport Z introdus de două ori: o singură înregistrare; reconciliere fără diferențe.
        $z = ['fiscal_date' => '2027-01-15', 'z_number' => 42, 'total' => '60.00', 'cash' => '36.00', 'card' => '24.00'];
        $this->assertTrue($sales->recordZ($register, $z)['created']);
        $second = $sales->recordZ($register, $z);
        $this->assertFalse($second['created']);
        $this->assertSame(1, ZReport::count());
        $rec = $sales->reconcile($second['report']);
        $this->assertSame('0.00', $rec['diferenta_plati']);
        $this->assertSame('0.00', $rec['diferenta_detaliat']);

        // Registrul și soldurile derivate coincid; trasabilitate în ambele sensuri.
        foreach ([[$this->lab, $this->raw], [$this->lab, $this->gelato], [$this->shop, $this->gelato]] as [$w, $i]) {
            $this->assertSame($this->stock->ledgerBalance($w->id, $i->id), $this->stock->balance($w->id, $i->id));
        }
        $prod = app(ProductionService::class);
        $this->assertSame('L-TEST-1', $prod->traceBack($order->lot)['ingrediente'][0]['sursa']['lot']);
        $this->assertSame('PF-LOT-1', $prod->traceForward($this->rawLot)['produse'][0]['lot']);
    }

    public function test_negative_stock_is_blocked_and_document_stays_draft(): void
    {
        $doc = $this->doc('consum', $this->lab);
        $doc->lines()->create(['item_id' => $this->raw->id, 'lot_id' => $this->rawLot->id, 'unit_id' => $this->kg->id, 'quantity' => 11, 'base_quantity' => 11]);
        try {
            $this->stock->confirm($doc);
            $this->fail('Trebuia refuzat.');
        } catch (StockException $e) {
            $this->assertStringContainsString('Stoc insuficient', $e->getMessage());
        }
        $this->assertSame('ciorna', $doc->fresh()->status);
        $this->assertSame('10.000000', $this->stock->balance($this->lab->id, $this->raw->id));
    }

    public function test_reversal_restores_stock_once_and_ledger_is_immutable(): void
    {
        $doc = $this->doc('pierdere', $this->lab);
        $doc->lines()->create(['item_id' => $this->raw->id, 'lot_id' => $this->rawLot->id, 'unit_id' => $this->kg->id, 'quantity' => 3, 'base_quantity' => 3]);
        $this->stock->confirm($doc);
        $this->stock->confirm($doc->fresh());
        $this->assertSame('7.000000', $this->stock->balance($this->lab->id, $this->raw->id));

        $storno = $this->stock->reverse($doc, 'Introdus greșit');
        $again = $this->stock->reverse($doc->fresh(), 'Introdus greșit');
        $this->assertSame($storno->id, $again->id);
        $this->assertSame('stornat', $doc->fresh()->status);
        $this->assertSame('10.000000', $this->stock->balance($this->lab->id, $this->raw->id));
        $this->assertSame('10.000000', $this->stock->ledgerBalance($this->lab->id, $this->raw->id));

        $this->expectException(\LogicException::class);
        StockMovement::first()->update(['quantity' => 1]);
    }

    public function test_reversal_is_refused_when_stock_was_already_used(): void
    {
        $order = $this->produce();
        $tr = $this->doc('transfer', $this->lab, ['dest_warehouse_id' => $this->shop->id]);
        $tr->lines()->create(['item_id' => $this->gelato->id, 'lot_id' => $order->lot_id, 'unit_id' => $this->kg->id, 'quantity' => 2, 'base_quantity' => 2]);
        $this->stock->confirm($tr);
        $this->expectException(StockException::class);
        app(ProductionService::class)->reverse($order, 'Test');
    }

    public function test_unit_conversion_requires_explicit_factor_and_fefo_orders_by_expiry(): void
    {
        $l = Unit::create(['code' => 'l', 'name' => 'litru', 'dimension' => 'volum']);
        try {
            $this->stock->toBase($this->raw, $l->id, '1');
            $this->fail('Conversia litri → kg fără coeficient trebuia refuzată.');
        } catch (StockException) {
        }
        $this->raw->conversions()->create(['unit_id' => $l->id, 'factor' => '1.03']);
        $this->assertSame('2.060000', $this->stock->toBase($this->raw->fresh(), $l->id, '2'));

        $rec = $this->doc('receptie', $this->lab);
        $rec->lines()->create(['item_id' => $this->raw->id, 'unit_id' => $this->kg->id, 'quantity' => 5, 'base_quantity' => 5, 'unit_cost' => 22, 'lot_code' => 'L-TEST-0', 'expires_on' => '2027-03-01']);
        $this->stock->confirm($rec);
        $picks = $this->stock->suggestFefo($this->lab->id, $this->raw->id, '7');
        $this->assertSame(['L-TEST-0', 'L-TEST-1'], array_map(fn ($p) => $p['lot']->code, $picks));
        $this->assertSame(['5.000000', '2.000000'], array_column($picks, 'quantity'));
    }
}
