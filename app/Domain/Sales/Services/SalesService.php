<?php

namespace App\Domain\Sales\Services;

use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Sales\Models\CashRegister;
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
            $mapping = PluMapping::where('plu', $r['plu'])
                ->where(fn ($q) => $q->where('cash_register_id', $register->id)->orWhereNull('cash_register_id'))
                ->orderByRaw('cash_register_id IS NULL')->first();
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
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return ['report' => ZReport::where('cash_register_id', $register->id)->where('z_number', $data['z_number'])->firstOrFail(), 'created' => false];
        }

        return ['report' => $report, 'created' => true];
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
