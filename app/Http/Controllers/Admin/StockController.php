<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Scope;
use App\Domain\Access\Audit;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\ReportService;
use App\Http\Controllers\Controller;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function index(Request $request)
    {
        $ids = Scope::warehouseIds($request->user(), 'stoc.vede');
        $rows = DB::table('stock_balances as b')->join('items as i', 'i.id', '=', 'b.item_id')->join('lots as l', 'l.id', '=', 'b.lot_id')
            ->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')->join('units as u', 'u.id', '=', 'i.base_unit_id')
            ->whereIn('b.warehouse_id', $ids ?: [0])->where('b.quantity', '<>', 0)
            ->when($request->query('warehouse'), fn ($q, $v) => $q->where('b.warehouse_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where('i.name', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderBy('w.code')->orderBy('i.name')->orderByRaw('l.expires_on IS NULL, l.expires_on')
            ->get(['w.code as wh', 'i.id as item_id', 'i.name', 'i.min_stock', 'l.id as lot_id', 'l.code as lot', 'l.expires_on', 'b.quantity', 'u.code as um', 'l.unit_cost']);
        $totals = $rows->groupBy('item_id')->map(fn ($g) => $g->sum('quantity'));

        return view('admin.stock.index', ['rows' => $rows, 'totals' => $totals, 'warehouses' => Scope::warehouses($request->user(), 'stoc.vede')->get()]);
    }

    /** Fișa de magazie: toate mișcările unui articol, cu sold progresiv. */
    public function ledger(Request $request, Item $item)
    {
        $ids = Scope::warehouseIds($request->user(), 'stoc.vede');
        $movements = StockMovement::with('lot', 'document')->where('item_id', $item->id)->whereIn('warehouse_id', $ids ?: [0])
            ->when($request->query('warehouse'), fn ($q, $v) => $q->where('warehouse_id', $v))->orderBy('id')->get();

        return view('admin.stock.ledger', ['item' => $item->load('baseUnit'), 'movements' => $movements, 'warehouses' => Scope::warehouses($request->user(), 'stoc.vede')->get()]);
    }

    public function reports(Request $request, ReportService $reports)
    {
        $key = $request->query('raport');
        $data = null;
        if ($key) {
            abort_unless(isset(ReportService::REPORTS[$key]), 404);
            $u = $request->user();
            $data = $reports->run($key, Scope::warehouseIds($u, 'rapoarte.vede'), $u->locationScope('rapoarte.vede'), $request->query('from'), $request->query('to'), (int) $request->query('warehouse') ?: null);
            $format = $request->query('format');
            if ($format) {
                // Exportul se verifică separat pe server, nu doar prin ascunderea butonului.
                abort_unless($u->allows('rapoarte.exporta'), 403);
                Audit::log('raport.exportat', null, ['raport' => $key, 'format' => $format, 'from' => $request->query('from'), 'to' => $request->query('to')]);
                $name = 'raport-'.$key.'-'.now()->format('Ymd-His');
                if ($format === 'csv') {
                    return response()->streamDownload(function () use ($data) {
                        $out = fopen('php://output', 'w');
                        fwrite($out, "\xEF\xBB\xBF");
                        fputcsv($out, $data['columns'], ';', '"', '');
                        foreach ($data['rows'] as $r) {
                            fputcsv($out, array_map(fn ($v) => self::csvSafe($v), $r), ';', '"', '');
                        }
                        fclose($out);
                    }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }
                $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
                $pdf->loadHtml(view('admin.reports.pdf', ['title' => ReportService::REPORTS[$key], 'data' => $data, 'from' => $request->query('from'), 'to' => $request->query('to')])->render());
                $pdf->setPaper('A4', 'landscape');
                $pdf->render();

                return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"']);
            }
        }

        return view('admin.reports.index', ['reports' => ReportService::REPORTS, 'key' => $key, 'data' => $data, 'warehouses' => Scope::warehouses($request->user(), 'rapoarte.vede')->get()]);
    }

    /** Previne interpretarea celulelor ca formule în Excel (CSV injection). */
    public static function csvSafe(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '@', "\t", "\r"], true) ? "'".$v : $v;
    }
}
