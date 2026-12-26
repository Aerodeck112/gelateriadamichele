<?php

namespace Tests\Feature;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Lot;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\StockService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Documente concurente: procese separate, conexiuni separate, tranzacții reale. */
class ErpConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_documents_cannot_overdraw_and_same_document_posts_once(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl indisponibil.');
        }
        $stock = app(StockService::class);
        $kg = Unit::create(['code' => 'kg', 'name' => 'kilogram', 'dimension' => 'masa']);
        $lab = Warehouse::create(['code' => 'LAB', 'name' => 'Laborator', 'type' => 'laborator']);
        $item = Item::create(['sku' => 'MP-C', 'name' => 'Materie test', 'type' => 'materie_prima', 'base_unit_id' => $kg->id]);
        $mk = function (string $type, array $line) use ($lab, $item, $kg) {
            $d = StockDocument::create(['type' => $type, 'number' => StockService::nextNumber('C'), 'warehouse_id' => $lab->id, 'doc_date' => today()]);
            $d->lines()->create(['item_id' => $item->id, 'unit_id' => $kg->id] + $line);

            return $d;
        };
        $stock->confirm($mk('receptie', ['quantity' => 10, 'base_quantity' => 10, 'unit_cost' => 20, 'lot_code' => 'LC']));
        $lot = Lot::firstOrFail();

        // A: opt documente diferite de câte 6 kg, simultan → exact unul reușește.
        $docs = [];
        for ($i = 0; $i < 8; $i++) {
            $docs[] = $mk('consum', ['lot_id' => $lot->id, 'quantity' => 6, 'base_quantity' => 6])->id;
        }
        // B: același document de 1 kg confirmat din opt procese → o singură mișcare.
        $same = $mk('consum', ['lot_id' => $lot->id, 'quantity' => 1, 'base_quantity' => 1])->id;
        $jobs = [...$docs, ...array_fill(0, 8, $same)];

        DB::disconnect();
        $start = microtime(true) + 0.5;
        $pids = [];
        foreach ($jobs as $id) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::reconnect();
                usleep(max(0, (int) (($start - microtime(true)) * 1e6)));
                try {
                    app(StockService::class)->confirm(StockDocument::findOrFail($id));
                    $code = 0;
                } catch (\Throwable) {
                    $code = 1;
                }
                posix_kill(getmypid(), $code === 0 ? SIGKILL : SIGTERM); // ieșire fără handler-ele PHPUnit
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();

        $this->assertSame(1, StockDocument::whereIn('id', $docs)->where('status', 'confirmat')->count());
        $this->assertSame(7, StockDocument::whereIn('id', $docs)->where('status', 'ciorna')->count());
        $this->assertSame(1, StockMovement::where('stock_document_id', $same)->count());
        $this->assertSame('3.000000', $stock->balance($lab->id, $item->id));
        $this->assertSame('3.000000', $stock->ledgerBalance($lab->id, $item->id));
    }
}
