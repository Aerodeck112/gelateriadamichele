<?php

namespace App\Domain\Inventory\Services;

use Illuminate\Support\Facades\DB;

/**
 * Rapoarte. Metodă de cost: identificare specifică pe lot (costul de intrare al lotului; pentru produse finite,
 * costul materialelor consumate / cantitatea reală). Manopera, utilitățile și regia NU sunt incluse.
 */
class ReportService
{
    public const REPORTS = [
        'stoc' => 'Stoc pe gestiune și lot', 'consum' => 'Consum', 'productie' => 'Producție', 'pierderi' => 'Pierderi și diferențe de inventar',
        'transferuri' => 'Transferuri', 'costuri' => 'Costuri de producție', 'incasari' => 'Încasări (rapoarte Z)', 'diferente' => 'Diferențe pe casă', 'marja' => 'Marjă estimată',
    ];

    /** @return array{columns: string[], rows: array<int, array>, note: ?string} */
    public function run(string $report, array $warehouseIds, ?array $locationIds, ?string $from, ?string $to, ?int $warehouse = null): array
    {
        $from ??= now()->startOfMonth()->toDateString();
        $to ??= now()->toDateString();
        $wh = $warehouse && in_array($warehouse, $warehouseIds, true) ? [$warehouse] : ($warehouseIds ?: [0]);
        $mv = fn (array $kinds) => DB::table('stock_movements as m')->join('items as i', 'i.id', '=', 'm.item_id')->join('lots as l', 'l.id', '=', 'm.lot_id')
            ->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')->join('stock_documents as d', 'd.id', '=', 'm.stock_document_id')
            ->whereIn('m.warehouse_id', $wh)->whereIn('m.kind', $kinds)->whereBetween('d.doc_date', [$from, $to]);
        $reg = fn ($q) => $locationIds === null ? $q : $q->whereIn('r.location_id', $locationIds ?: [0]);

        switch ($report) {
            case 'stoc':
                $rows = DB::table('stock_balances as b')->join('items as i', 'i.id', '=', 'b.item_id')->join('lots as l', 'l.id', '=', 'b.lot_id')
                    ->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')->join('units as u', 'u.id', '=', 'i.base_unit_id')
                    ->whereIn('b.warehouse_id', $wh)->where('b.quantity', '<>', 0)->orderBy('w.code')->orderBy('i.name')->orderBy('l.expires_on')
                    ->get(['w.code', 'i.name', 'l.code as lot', 'l.expires_on', 'b.quantity', 'u.code as um', 'l.unit_cost', DB::raw('ROUND(b.quantity * l.unit_cost, 2) as valoare')]);

                return $this->out(['Gestiune', 'Articol', 'Lot', 'Expiră', 'Cantitate', 'UM', 'Cost unitar', 'Valoare (lei)'], $rows, 'Situație la momentul generării (nu depinde de perioadă).');
            case 'consum':
                $rows = $mv(['consum', 'productie_consum'])->groupBy('w.code', 'i.name')->orderBy('w.code')->orderBy('i.name')
                    ->get(['w.code', 'i.name', DB::raw('-SUM(m.quantity) as cantitate'), DB::raw('-SUM(m.value) as valoare')]);

                return $this->out(['Gestiune', 'Articol', 'Cantitate', 'Valoare (lei)'], $rows);
            case 'productie':
            case 'costuri':
                $rows = DB::table('production_orders as o')->join('items as i', 'i.id', '=', 'o.item_id')->join('warehouses as w', 'w.id', '=', 'o.warehouse_id')
                    ->whereIn('o.warehouse_id', $wh)->where('o.status', 'confirmat')->whereBetween('o.production_date', [$from, $to])->orderBy('o.production_date')
                    ->get(['o.number', 'o.production_date', 'w.code', 'i.name', 'o.lot_code', 'o.planned_quantity', 'o.actual_quantity', 'o.loss_quantity', 'o.total_cost', 'o.unit_cost']);

                return $this->out(['Fișă', 'Data', 'Gestiune', 'Produs', 'Lot', 'Planificat', 'Realizat', 'Pierdere', 'Cost materiale (lei)', 'Cost / unitate'], $rows, 'Cost = materiale consumate, fără manoperă, utilități și regie.');
            case 'pierderi':
                $rows = $mv(['pierdere', 'inventar_diferenta'])->groupBy('w.code', 'i.name', 'm.kind')->orderBy('w.code')->orderBy('i.name')
                    ->get(['w.code', 'i.name', 'm.kind', DB::raw('SUM(m.quantity) as cantitate'), DB::raw('SUM(m.value) as valoare')]);

                return $this->out(['Gestiune', 'Articol', 'Fel', 'Cantitate', 'Valoare (lei)'], $rows, 'Valorile negative sunt lipsuri; cele pozitive sunt plusuri de inventar.');
            case 'transferuri':
                $rows = DB::table('stock_documents as d')->join('stock_document_lines as s', 's.stock_document_id', '=', 'd.id')->join('items as i', 'i.id', '=', 's.item_id')
                    ->join('warehouses as w', 'w.id', '=', 'd.warehouse_id')->join('warehouses as w2', 'w2.id', '=', 'd.dest_warehouse_id')
                    ->where('d.type', 'transfer')->where('d.status', 'confirmat')->whereBetween('d.doc_date', [$from, $to])
                    ->where(fn ($q) => $q->whereIn('d.warehouse_id', $wh)->orWhereIn('d.dest_warehouse_id', $wh))->orderBy('d.doc_date')
                    ->get(['d.number', 'd.doc_date', 'w.code as sursa', 'w2.code as destinatie', 'i.name', 's.base_quantity', 'd.transfer_state']);

                return $this->out(['Document', 'Data', 'Din', 'În', 'Articol', 'Cantitate', 'Stare'], $rows);
            case 'incasari':
                $rows = $reg(DB::table('z_reports as z')->join('cash_registers as r', 'r.id', '=', 'z.cash_register_id')->join('locations as lo', 'lo.id', '=', 'r.location_id'))
                    ->whereBetween('z.fiscal_date', [$from, $to])->orderBy('z.fiscal_date')
                    ->get(['lo.name', 'r.serial', 'z.fiscal_date', 'z.z_number', 'z.cash', 'z.card', 'z.other', 'z.total']);

                return $this->out(['Locație', 'Casă', 'Data fiscală', 'Nr. Z', 'Numerar', 'Card', 'Alte plăți', 'Total (lei)'], $rows, 'Încasările provin exclusiv din rapoartele Z; vânzările detaliate importate nu se adună peste acestea.');
            case 'diferente':
                $rows = $reg(DB::table('z_reports as z')->join('cash_registers as r', 'r.id', '=', 'z.cash_register_id'))
                    ->leftJoin(DB::raw('(SELECT cash_register_id, fiscal_date, SUM(amount) AS detaliat FROM sales_lines GROUP BY cash_register_id, fiscal_date) s'),
                        fn ($j) => $j->on('s.cash_register_id', '=', 'z.cash_register_id')->on('s.fiscal_date', '=', 'z.fiscal_date'))
                    ->whereBetween('z.fiscal_date', [$from, $to])->orderBy('z.fiscal_date')
                    ->get(['r.serial', 'z.fiscal_date', 'z.z_number', 'z.total', DB::raw('z.total - (z.cash + z.card + z.other) as dif_plati'), 's.detaliat', DB::raw('z.total - s.detaliat as dif_detaliat')]);

                return $this->out(['Casă', 'Data fiscală', 'Nr. Z', 'Total Z', 'Diferență plăți', 'Vânzări detaliate', 'Diferență detaliat'], $rows, 'Câmp gol la „Vânzări detaliate” = nu există import pentru acea zi.');
            case 'marja':
                // Marjă doar unde există atât vânzări detaliate (venit pe produs), cât și descărcare de stoc cu cost (lot).
                $rows = $reg(DB::table('sales_lines as s')->join('cash_registers as r', 'r.id', '=', 's.cash_register_id')->join('items as i', 'i.id', '=', 's.item_id')
                    ->join('plu_mappings as p', fn ($j) => $j->on('p.plu', '=', 's.plu')->on('p.item_id', '=', 's.item_id')))
                    ->leftJoin(DB::raw('(SELECT item_id, SUM(quantity * unit_cost) / NULLIF(SUM(quantity), 0) AS cost FROM stock_movements WHERE kind = \'vanzare\' GROUP BY item_id) c'), 'c.item_id', '=', 's.item_id')
                    ->whereBetween('s.fiscal_date', [$from, $to])->groupBy('i.name', 'c.cost')
                    ->get(['i.name', DB::raw('SUM(s.quantity * p.base_quantity_per_unit) as cantitate'), DB::raw('SUM(s.amount) as venit'),
                        DB::raw('ROUND(SUM(s.quantity * p.base_quantity_per_unit) * c.cost, 2) as cost_materiale'),
                        DB::raw('ROUND(SUM(s.amount) - SUM(s.quantity * p.base_quantity_per_unit) * c.cost, 2) as marja')]);

                return $this->out(['Produs', 'Cantitate vândută', 'Venit cu TVA (lei)', 'Cost materiale (lei)', 'Marjă brută estimată (lei)'], $rows,
                    'ESTIMARE: venit cu TVA din vânzările detaliate importate, cost doar materiale (media loturilor vândute). Rândurile fără cost nu au date suficiente și nu se calculează.');
        }
        abort(404);
    }

    private function out(array $columns, $rows, ?string $note = null): array
    {
        return ['columns' => $columns, 'rows' => $rows->map(fn ($r) => array_values((array) $r))->all(), 'note' => $note];
    }
}
