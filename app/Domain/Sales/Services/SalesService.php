<?php

namespace App\Domain\Sales\Services;

use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\Device;
use App\Domain\Sales\Models\DeviceSale;
use App\Domain\Sales\Models\PluMapping;
use App\Domain\Sales\Models\SalesImport;
use App\Domain\Sales\Models\SalesLine;
use App\Domain\Sales\Models\ZReport;
use App\Support\Dec;
use Illuminate\Support\Facades\DB;

/**
 * Vânzări detaliate (import CSV, mapare PLU → produs) și rapoarte Z.
 * Veniturile se raportează din rapoartele Z; liniile detaliate servesc doar descărcării stocului și reconcilierii,
 * astfel încât încasările să nu fie numărate de două ori. Un total Z nu scade stoc pe arome.
 * Nu se emit documente fiscale din aplicație.
 */
class SalesService
{
    public const FIELDS = ['fiscal_date', 'receipt_no', 'line_no', 'plu', 'quantity', 'amount'];

    public function __construct(private StockService $stock)
    {
    }

    /**
     * @param  array<string,string>  $map  câmp intern => nume coloană din CSV
     * @return array{rows: array, errors: array, new: int, duplicate: int}
     */
    public function preview(CashRegister $register, string $csv, array $map, string $delimiter = ','): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($csv)), fn ($l) => $l !== ''));
        $header = array_map('trim', str_getcsv(array_shift($lines) ?? '', $delimiter, '"', ''));
        $errors = [];
        foreach (self::FIELDS as $f) {
            if (! isset($map[$f]) || ! in_array($map[$f], $header, true)) {
                $errors[] = "Coloana pentru „{$f}” lipsește din fișier.";
            }
        }
        if ($errors) {
            return ['rows' => [], 'errors' => $errors, 'new' => 0, 'duplicate' => 0];
        }
        $idx = array_flip($header);
        $rows = [];
        $seen = [];
        $new = $dup = 0;
        foreach ($lines as $n => $line) {
            $cells = str_getcsv($line, $delimiter, '"', '');
            $r = [];
            foreach (self::FIELDS as $f) {
                $r[$f] = trim($cells[$idx[$map[$f]]] ?? '');
            }
            $r['quantity'] = str_replace(',', '.', $r['quantity']);
            $r['amount'] = str_replace(',', '.', $r['amount']);
            $rowNo = $n + 2;
            $date = \DateTime::createFromFormat('!Y-m-d', $r['fiscal_date']) ?: \DateTime::createFromFormat('!d.m.Y', $r['fiscal_date']);
            if (! $date) {
                $errors[] = "Rândul {$rowNo}: dată fiscală invalidă.";
                continue;
            }
            $r['fiscal_date'] = $date->format('Y-m-d');
            if (! is_numeric($r['quantity']) || ! is_numeric($r['amount']) || ! ctype_digit($r['line_no']) || $r['receipt_no'] === '') {
                $errors[] = "Rândul {$rowNo}: valori invalide.";
                continue;
            }
            $mapping = $this->mappingFor($register, $r['plu']);
            if (! $mapping) {
                $errors[] = "Rândul {$rowNo}: PLU {$r['plu']} nu are produs asociat.";
                continue;
            }
            $key = "{$r['fiscal_date']}|{$r['receipt_no']}|{$r['line_no']}";
            $exists = isset($seen[$key]) || SalesLine::where('cash_register_id', $register->id)->where('fiscal_date', $r['fiscal_date'])
                ->where('receipt_no', $r['receipt_no'])->where('line_no', $r['line_no'])->exists();
            $seen[$key] = true;
            $exists ? $dup++ : $new++;
            $rows[] = $r + ['item_id' => $mapping->item_id, 'base_quantity' => Dec::mul($r['quantity'], $mapping->base_quantity_per_unit), 'duplicate' => $exists];
        }

        return ['rows' => $rows, 'errors' => $errors, 'new' => $new, 'duplicate' => $dup];
    }

    /** Confirmare: inserează doar liniile noi și descarcă stocul o singură dată (FEFO din gestiunea casei). */
    public function confirm(CashRegister $register, string $csv, array $map, ?int $userId = null, ?string $filename = null, string $delimiter = ','): SalesImport
    {
        $preview = $this->preview($register, $csv, $map, $delimiter);
        if ($preview['errors']) {
            throw new StockException("Importul are erori și nu poate fi confirmat:\n".implode("\n", $preview['errors']));
        }

        return DB::transaction(function () use ($register, $csv, $preview, $userId, $filename) {
            CashRegister::whereKey($register->id)->lockForUpdate()->first(); // serializează importurile pe aceeași casă
            $import = SalesImport::create([
                'cash_register_id' => $register->id, 'file_hash' => hash('sha256', $csv), 'filename' => $filename,
                'status' => 'confirmat', 'lines_total' => count($preview['rows']), 'created_by' => $userId,
            ]);
            $perItem = [];
            $new = 0;
            foreach ($preview['rows'] as $r) {
                $inserted = DB::table('sales_lines')->insertOrIgnore([
                    'sales_import_id' => $import->id, 'cash_register_id' => $register->id, 'fiscal_date' => $r['fiscal_date'],
                    'receipt_no' => $r['receipt_no'], 'line_no' => $r['line_no'], 'plu' => $r['plu'],
                    'quantity' => Dec::qty($r['quantity']), 'amount' => Dec::money($r['amount']), 'item_id' => $r['item_id'],
                ]);
                if ($inserted) {
                    $new++;
                    $perItem[$r['item_id']] = Dec::add($perItem[$r['item_id']] ?? 0, $r['base_quantity']);
                }
            }
            $import->update(['lines_new' => $new, 'lines_duplicate' => count($preview['rows']) - $new]);

            if ($perItem) {
                $doc = StockDocument::create([
                    'type' => 'vanzare', 'number' => StockService::nextNumber('VNZ'), 'status' => 'ciorna',
                    'warehouse_id' => $register->warehouse_id, 'doc_date' => today(),
                    'idempotency_key' => 'vanzari-import-'.$import->id, 'created_by' => $userId,
                ]);
                foreach ($perItem as $itemId => $qty) {
                    foreach ($this->stock->suggestFefo($register->warehouse_id, $itemId, $qty) as $pick) {
                        $unitId = $pick['lot']->item->base_unit_id;
                        $doc->lines()->create([
                            'item_id' => $itemId, 'lot_id' => $pick['lot']->id, 'unit_id' => $unitId,
                            'quantity' => $pick['quantity'], 'base_quantity' => $pick['quantity'],
                        ]);
                    }
                }
                $this->stock->confirm($doc, $userId);
                $import->update(['stock_document_id' => $doc->id]);
            }

            return $import;
        }, 5);
    }

    /**
     * Înregistrează un raport Z. Cheia unică este (casă, număr Z); data fiscală se păstrează distinct.
     *
     * @return array{report: ZReport, created: bool}
     */
    public function recordZ(CashRegister $register, array $data, ?int $userId = null, string $source = 'manual'): array
    {
        $existing = ZReport::where('cash_register_id', $register->id)->where('z_number', $data['z_number'])->first();
        if ($existing) {
            return ['report' => $existing, 'created' => false];
        }
        try {
            $report = ZReport::create([
                'cash_register_id' => $register->id, 'fiscal_date' => $data['fiscal_date'], 'z_number' => $data['z_number'],
                'total' => Dec::money($data['total']), 'cash' => Dec::money($data['cash'] ?? 0), 'card' => Dec::money($data['card'] ?? 0),
                'other' => Dec::money($data['other'] ?? 0), 'source' => $source, 'created_by' => $userId,
                'vat_breakdown' => $data['vat_breakdown'] ?? null, 'receipts_count' => $data['receipts_count'] ?? null, 'device_id' => $data['device_id'] ?? null,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return ['report' => ZReport::where('cash_register_id', $register->id)->where('z_number', $data['z_number'])->firstOrFail(), 'created' => false];
        }

        return ['report' => $report, 'created' => true];
    }

    /** Maparea PLU valabilă pentru o casă: cea proprie casei are întâietate față de cea comună tuturor caselor. */
    public function mappingFor(CashRegister $register, string $plu): ?PluMapping
    {
        return PluMapping::where('plu', $plu)
            ->where(fn ($q) => $q->where('cash_register_id', $register->id)->orWhereNull('cash_register_id'))
            ->orderByRaw('cash_register_id IS NULL')->first();
    }

    /**
     * Înregistrează un bon raportat de tabletă, DUPĂ ce a fost emis de aparatul fiscal. Idempotent pe uuid.
     * Un bon deja emis nu se pierde niciodată: PLU necunoscut, stoc insuficient sau totaluri care nu se leagă
     * duc la starea „de_verificat”, nu la refuz. Liniile intră în aceeași tabelă ca importul CSV, cu aceeași cheie
     * naturală (casă, dată fiscală, bon, linie), deci un import ulterior al acelorași bonuri nu mai scade stocul.
     *
     * @param  array{uuid:string, receipt_no:string, issued_at:\DateTimeInterface, total_bani:int,
     *     lines: array<int, array{plu:string, quantity:string, unit_price_bani:int}>, payments: array<int, array{code:string, amount_bani:int}>}  $data
     * @return array{sale: DeviceSale, created: bool, conflict: bool}
     */
    public function recordDeviceSale(CashRegister $register, array $data, ?Device $device = null): array
    {
        $hash = hash('sha256', json_encode([$data['receipt_no'], $data['issued_at']->format('c'), $data['total_bani'], $data['lines'], $data['payments']]));
        $replay = function () use ($register, $data, $hash): ?array {
            $sale = DeviceSale::where('uuid', $data['uuid'])->first();

            return $sale ? ['sale' => $sale, 'created' => false, 'conflict' => $sale->cash_register_id !== $register->id || ! hash_equals($sale->payload_hash, $hash)] : null;
        };
        try {
            return DB::transaction(function () use ($register, $data, $device, $hash, $replay) {
                CashRegister::whereKey($register->id)->lockForUpdate()->first(); // serializează vânzările și importurile pe aceeași casă
                if ($existing = $replay()) {
                    return $existing;
                }
                $paid = ['numerar' => 0, 'card' => 0];
                foreach ($data['payments'] as $p) {
                    $paid[$p['code']] += $p['amount_bani'];
                }
                $date = $data['issued_at']->format('Y-m-d');
                $sale = DeviceSale::create([
                    'uuid' => $data['uuid'], 'cash_register_id' => $register->id, 'device_id' => $device?->id, 'receipt_no' => $data['receipt_no'],
                    'issued_at' => $data['issued_at'], 'fiscal_date' => $date, 'total' => Dec::fromBani($data['total_bani']),
                    'cash' => Dec::fromBani($paid['numerar']), 'card' => Dec::fromBani($paid['card']), 'payload_hash' => $hash,
                ]);
                $warnings = [];
                $sum = 0;
                $duplicate = false;
                foreach (array_values($data['lines']) as $i => $l) {
                    $bani = Dec::toBani(Dec::of($l['quantity'])->multipliedBy($l['unit_price_bani'])->dividedBy(100, 6, \Brick\Math\RoundingMode::HalfUp));
                    $sum += $bani;
                    $inserted = DB::table('sales_lines')->insertOrIgnore([
                        'device_sale_id' => $sale->id, 'cash_register_id' => $register->id, 'fiscal_date' => $date, 'receipt_no' => $data['receipt_no'],
                        'line_no' => $i + 1, 'plu' => $l['plu'], 'quantity' => Dec::qty($l['quantity']), 'amount' => Dec::fromBani($bani), 'stock_pending' => true,
                    ]);
                    $duplicate = $duplicate || ! $inserted;
                }
                if ($duplicate) {
                    $warnings[] = ['cod' => 'bon_duplicat', 'mesaj' => "Bonul {$data['receipt_no']} din {$date} era deja înregistrat pentru această casă; liniile existente nu au fost dublate."];
                }
                if ($sum !== $data['total_bani']) {
                    $warnings[] = ['cod' => 'total_diferit', 'mesaj' => 'Suma liniilor ('.Dec::fromBani($sum).') diferă de totalul bonului ('.Dec::fromBani($data['total_bani']).').'];
                }
                if (array_sum($paid) !== $data['total_bani']) {
                    $warnings[] = ['cod' => 'plati_diferite', 'mesaj' => 'Suma plăților ('.Dec::fromBani(array_sum($paid)).') diferă de totalul bonului ('.Dec::fromBani($data['total_bani']).').'];
                }
                $sale->warnings = $warnings;

                return ['sale' => $this->deductPending($sale, $register), 'created' => true, 'conflict' => false];
            }, 5);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return $replay() ?? throw $e; // același uuid trimis în paralel pe altă casă
        }
    }

    /** Reia descărcarea stocului pentru liniile rămase în așteptare (după ce s-a adăugat maparea PLU sau stocul). */
    public function reprocessDeviceSale(DeviceSale $sale, ?int $userId = null): DeviceSale
    {
        return DB::transaction(function () use ($sale, $userId) {
            $register = CashRegister::whereKey($sale->cash_register_id)->lockForUpdate()->firstOrFail();

            return $this->deductPending(DeviceSale::whereKey($sale->id)->lockForUpdate()->firstOrFail(), $register, $userId);
        }, 5);
    }

    /** Descarcă stocul (FEFO, gestiunea casei) pentru liniile în așteptare; fiecare linie se descarcă cel mult o dată. */
    private function deductPending(DeviceSale $sale, CashRegister $register, ?int $userId = null): DeviceSale
    {
        $warnings = array_values(array_filter($sale->warnings ?? [], fn ($w) => ! in_array($w['cod'], ['plu_necunoscut', 'stoc_insuficient'], true)));
        $perItem = [];
        foreach (SalesLine::where('device_sale_id', $sale->id)->where('stock_pending', true)->orderBy('line_no')->get() as $line) {
            $mapping = $this->mappingFor($register, $line->plu);
            if (! $mapping) {
                $warnings[] = ['cod' => 'plu_necunoscut', 'linie' => $line->line_no, 'mesaj' => "PLU {$line->plu} nu are produs asociat; stocul nu a fost descărcat pentru această linie."];
                continue;
            }
            $line->update(['item_id' => $mapping->item_id]);
            $perItem[$mapping->item_id]['qty'] = Dec::add($perItem[$mapping->item_id]['qty'] ?? 0, Dec::mul($line->quantity, $mapping->base_quantity_per_unit));
            $perItem[$mapping->item_id]['lines'][] = $line;
        }
        foreach ($perItem as $itemId => $group) {
            try {
                DB::transaction(function () use ($sale, $register, $itemId, $group, $userId) {
                    $picks = $this->stock->suggestFefo($register->warehouse_id, $itemId, $group['qty']);
                    $doc = StockDocument::create([
                        'type' => 'vanzare', 'number' => StockService::nextNumber('VNZ'), 'status' => 'ciorna', 'warehouse_id' => $register->warehouse_id,
                        'doc_date' => $sale->fiscal_date, 'idempotency_key' => 'vanzare-tableta-'.$sale->id.'-'.$group['lines'][0]->id, 'created_by' => $userId,
                    ]);
                    foreach ($picks as $pick) {
                        $doc->lines()->create([
                            'item_id' => $itemId, 'lot_id' => $pick['lot']->id, 'unit_id' => $pick['lot']->item->base_unit_id,
                            'quantity' => $pick['quantity'], 'base_quantity' => $pick['quantity'],
                        ]);
                    }
                    $this->stock->confirm($doc, $userId);
                    SalesLine::whereIn('id', array_map(fn ($l) => $l->id, $group['lines']))->update(['stock_pending' => false, 'stock_document_id' => $doc->id]);
                });
            } catch (StockException $e) {
                $warnings[] = ['cod' => 'stoc_insuficient', 'linie' => $group['lines'][0]->line_no, 'mesaj' => 'PLU '.$group['lines'][0]->plu.': '.$e->getMessage().' Stocul nu a fost descărcat.'];
            }
        }
        $sale->fill(['warnings' => $warnings ?: null, 'status' => $warnings ? 'de_verificat' : 'inregistrata'])->save();

        return $sale;
    }

    /** Reconciliere: plăți vs. total Z și vânzări detaliate vs. total Z, pe casă și dată fiscală. */
    public function reconcile(ZReport $z): array
    {
        $payments = Dec::of($z->cash)->plus(Dec::of($z->card))->plus(Dec::of($z->other));
        $hasDetail = SalesLine::where('cash_register_id', $z->cash_register_id)->whereDate('fiscal_date', $z->fiscal_date)->exists();
        $detail = SalesLine::where('cash_register_id', $z->cash_register_id)->whereDate('fiscal_date', $z->fiscal_date)->sum('amount');

        return [
            'total_z' => Dec::money($z->total),
            'plati' => Dec::money($payments),
            'diferenta_plati' => Dec::money(Dec::of($z->total)->minus($payments)),
            'detaliat' => $hasDetail ? Dec::money($detail) : null,
            'diferenta_detaliat' => $hasDetail ? Dec::money(Dec::of($z->total)->minus(Dec::of($detail))) : null,
        ];
    }

    public const Z_FIELDS = ['fiscal_date', 'z_number', 'total', 'cash', 'card', 'other'];

    /** Import CSV de rapoarte Z: rândurile deja existente (casă + număr Z) sunt sărite. */
    public function importZ(CashRegister $register, string $csv, array $map, ?int $userId, bool $dryRun, string $delimiter = ','): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($csv)), fn ($l) => $l !== ''));
        $header = array_map('trim', str_getcsv(array_shift($lines) ?? '', $delimiter, '"', ''));
        $idx = array_flip($header);
        $errors = [];
        foreach (['fiscal_date', 'z_number', 'total'] as $f) {
            if (! isset($map[$f], $idx[$map[$f]])) {
                $errors[] = "Coloana pentru „{$f}” lipsește din fișier.";
            }
        }
        $rows = [];
        $new = $dup = 0;
        foreach ($errors ? [] : $lines as $n => $line) {
            $cells = str_getcsv($line, $delimiter, '"', '');
            $r = [];
            foreach (self::Z_FIELDS as $f) {
                $r[$f] = isset($map[$f], $idx[$map[$f]]) ? str_replace(',', '.', trim($cells[$idx[$map[$f]]] ?? '')) : '0';
            }
            $date = \DateTime::createFromFormat('!Y-m-d', $r['fiscal_date']) ?: \DateTime::createFromFormat('!d.m.Y', $r['fiscal_date']);
            if (! $date || ! ctype_digit($r['z_number']) || ! is_numeric($r['total'])) {
                $errors[] = 'Rândul '.($n + 2).': valori invalide.';
                continue;
            }
            $r['fiscal_date'] = $date->format('Y-m-d');
            foreach (['cash', 'card', 'other'] as $f) {
                $r[$f] = is_numeric($r[$f]) ? $r[$f] : '0';
            }
            $exists = ZReport::where('cash_register_id', $register->id)->where('z_number', $r['z_number'])->exists();
            if (! $dryRun && ! $exists) {
                $exists = ! $this->recordZ($register, $r, $userId, 'import')['created'];
            }
            $exists ? $dup++ : $new++;
            $rows[] = $r + ['duplicate' => $exists];
        }

        return ['rows' => $rows, 'errors' => $errors, 'new' => $new, 'duplicate' => $dup];
    }
}
