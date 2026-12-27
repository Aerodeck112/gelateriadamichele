<?php

namespace Database\Seeders;

use App\Domain\Content\Models\Flavor;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Locations\Models\Location;
use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\PluMapping;
use Illuminate\Database\Seeder;

/**
 * Date de PROBĂ pentru testarea tabletelor: câte o gestiune și o casă de marcat pe locație, un produs finit pe aromă,
 * stoc inițial și catalogul PLU al tabletei. Prețurile, grupa de TVA și seriile sunt inventate și marcate ca atare;
 * se înlocuiesc cu datele reale înainte de folosire. Nu rulează în producție. Poate fi rulat de mai multe ori.
 */
class DemoCasaSeeder extends Seeder
{
    public function run(): void
    {
        abort_if(app()->environment('production'), 500, 'DemoCasaSeeder nu rulează în producție.');
        $kg = Unit::firstOrCreate(['code' => 'kg'], ['name' => 'kilogram', 'dimension' => 'masa']);
        $flavors = Flavor::orderBy('sort')->get();
        $items = [];
        foreach ($flavors as $i => $f) {
            $items[$f->id] = Item::firstOrCreate(['sku' => 'PROBA-PF-'.($i + 1)], ['name' => 'Gelato '.mb_strtolower($f->name), 'type' => 'produs_finit', 'base_unit_id' => $kg->id]);
            // Catalog comun tuturor caselor (fără casă anume): o cupă = 0,1 kg. Preț și grupă de TVA de probă.
            PluMapping::firstOrCreate(['cash_register_id' => null, 'plu' => (string) (101 + $i)], [
                'item_id' => $items[$f->id]->id, 'base_quantity_per_unit' => '0.1', 'display_name' => 'Cupă '.mb_strtolower($f->name),
                'price' => '10.00', 'vat_group' => 'B', 'category' => '[PROBĂ] Înghețată', 'color' => $f->color, 'sort' => $i,
            ]);
        }
        $stock = app(StockService::class);
        foreach (Location::orderBy('id')->get() as $n => $loc) {
            $wh = Warehouse::firstOrCreate(['code' => 'PROBA-L'.($n + 1)], ['name' => '[PROBĂ] Gestiune '.$loc->name, 'type' => 'vanzare', 'location_id' => $loc->id]);
            CashRegister::firstOrCreate(['serial' => 'PROBA-DP25-'.($n + 1)], ['location_id' => $loc->id, 'warehouse_id' => $wh->id, 'model' => 'Datecs DP-25']);
            if ($wh->wasRecentlyCreated && $items) {
                $doc = StockDocument::create(['type' => 'receptie', 'number' => StockService::nextNumber('PROBA'), 'warehouse_id' => $wh->id, 'doc_date' => today()]);
                foreach ($items as $it) {
                    $doc->lines()->create(['item_id' => $it->id, 'unit_id' => $kg->id, 'quantity' => 5, 'base_quantity' => 5, 'unit_cost' => 20,
                        'lot_code' => 'PROBA-'.$wh->id.'-'.$it->id, 'expires_on' => today()->addMonths(3)]);
                }
                $stock->confirm($doc);
            }
        }
    }
}
