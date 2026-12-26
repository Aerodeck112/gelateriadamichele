<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Scope;
use App\Domain\Content\Models\AvailabilityDay;
use App\Domain\Crm\Models\Inquiry;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Locations\Models\Location;
use App\Domain\Production\Models\ProductionOrder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $u = $request->user();
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        $locScope = $u->locationScope('panou.vede');
        $locations = Location::when($locScope !== null, fn ($q) => $q->whereIn('id', $locScope ?: [0]))->orderBy('sort')->get();
        $loc = $locations->firstWhere('id', (int) $request->query('location'));
        $locIds = $loc ? [$loc->id] : ($locScope === null ? null : $locations->pluck('id')->all());
        $d = [];

        if ($u->allows('stoc.vede')) {
            $wh = Scope::warehouses($u, 'stoc.vede')->when($loc, fn ($q) => $q->where('location_id', $loc->id))->pluck('id')->all() ?: [0];
            $bal = fn () => DB::table('stock_balances as b')->join('lots as l', 'l.id', '=', 'b.lot_id')->whereIn('b.warehouse_id', $wh)->where('b.quantity', '>', 0);
            $d['stoc_valoare'] = $bal()->sum(DB::raw('b.quantity * l.unit_cost'));
            $d['expira'] = $bal()->whereNotNull('l.expires_on')->whereBetween('l.expires_on', [now()->toDateString(), now()->addDays(7)->toDateString()])->count();
            $d['expirate'] = $bal()->whereNotNull('l.expires_on')->where('l.expires_on', '<', now()->toDateString())->count();
            $d['sub_prag'] = DB::table('items as i')->whereNotNull('i.min_stock')->where('i.active', true)
                ->whereRaw('(SELECT COALESCE(SUM(b.quantity), 0) FROM stock_balances b WHERE b.item_id = i.id AND b.warehouse_id IN ('.implode(',', array_map('intval', $wh)).')) < i.min_stock')->count();
            $d['tranzit'] = StockDocument::where('type', 'transfer')->where('status', 'confirmat')->where('transfer_state', 'expediat')
                ->where(fn ($q) => $q->whereIn('warehouse_id', $wh)->orWhereIn('dest_warehouse_id', $wh))->count();
            $d['ciorne'] = StockDocument::where('status', 'ciorna')->whereIn('warehouse_id', $wh)->count();
        }
        if ($u->allows('productie.vede')) {
            $wh = Scope::warehouseIds($u, 'productie.vede') ?: [0];
            $d['productie'] = ProductionOrder::where('status', 'confirmat')->whereIn('warehouse_id', $wh)->whereBetween('production_date', [$from, $to])
                ->selectRaw('COUNT(*) n, COALESCE(SUM(total_cost), 0) cost')->first();
        }
        if ($u->allows('vanzari.vede')) {
            $scope = $loc ? [$loc->id] : $u->locationScope('vanzari.vede');
            $d['incasari'] = DB::table('z_reports as z')->join('cash_registers as r', 'r.id', '=', 'z.cash_register_id')
                ->when($scope !== null, fn ($q) => $q->whereIn('r.location_id', $scope ?: [0]))->whereBetween('z.fiscal_date', [$from, $to])
                ->selectRaw('COUNT(*) n, COALESCE(SUM(z.total), 0) total, COALESCE(SUM(z.total - (z.cash + z.card + z.other)), 0) dif')->first();
        }
        if ($u->allows('cereri.vede')) {
            $d['cereri_noi'] = Inquiry::where('status', 'nou')->count();
            $d['cereri_termen'] = Inquiry::whereNotIn('status', ['finalizat', 'pierdut'])->whereNotNull('due_on')->where('due_on', '<', now()->toDateString())->count();
            $d['cereri_perioada'] = Inquiry::whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->count();
            $d['notificari_esuate'] = Inquiry::where('notification_status', 'esuat')->count();
        }
        if ($u->allows('disponibilitate.vede')) {
            $published = AvailabilityDay::whereDate('date', now()->toDateString())->pluck('location_id')->all();
            $d['fara_disponibilitate'] = Location::where('public_status', 'publicat')->where('commercial_status', 'activ')
                ->when($locIds !== null, fn ($q) => $q->whereIn('id', $locIds ?: [0]))->whereNotIn('id', $published ?: [0])->pluck('name');
        }
        if ($u->allows('locatii.vede')) {
            $d['locatii_neverificate'] = Location::where('commercial_status', 'neverificat')->orWhere('schedule_confirmed', false)->count();
        }

        return view('admin.dashboard.index', ['d' => $d, 'from' => $from, 'to' => $to, 'locations' => $locations, 'loc' => $loc]);
    }
}
