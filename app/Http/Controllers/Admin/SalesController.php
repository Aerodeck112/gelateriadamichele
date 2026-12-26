<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\SalesImport;
use App\Domain\Sales\Models\ZReport;
use App\Domain\Sales\Services\SalesService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SalesController extends Controller
{
    private const LABELS = [
        'fiscal_date' => 'Data fiscală', 'receipt_no' => 'Număr bon', 'line_no' => 'Număr linie', 'plu' => 'PLU', 'quantity' => 'Cantitate', 'amount' => 'Valoare',
        'z_number' => 'Număr Z', 'total' => 'Total', 'cash' => 'Numerar', 'card' => 'Card', 'other' => 'Alte plăți',
    ];

    public function __construct(private SalesService $sales)
    {
    }

    private function registers(Request $request, string $permission)
    {
        $ids = $request->user()->locationScope($permission);

        return CashRegister::with('location')->when($ids !== null, fn ($q) => $q->whereIn('location_id', $ids ?: [0]))->orderBy('serial');
    }

    private function register(Request $request, string $permission, $id): CashRegister
    {
        $r = CashRegister::findOrFail($id);
        abort_unless($request->user()->allows($permission, $r->location_id), 403, 'Nu aveți acces la această casă.');

        return $r;
    }

    public function zIndex(Request $request)
    {
        $registers = $this->registers($request, 'vanzari.vede')->get();
        $reports = ZReport::with('cashRegister.location')->whereIn('cash_register_id', $registers->pluck('id'))
            ->when($request->query('register'), fn ($q, $v) => $q->where('cash_register_id', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('fiscal_date', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('fiscal_date', '<=', $v))
            ->orderByDesc('fiscal_date')->orderByDesc('z_number')->paginate(31)->withQueryString();
        $reports->getCollection()->transform(fn ($z) => $z->setAttribute('rec', $this->sales->reconcile($z)));

        return view('admin.sales.z', ['reports' => $reports, 'registers' => $registers, 'editable' => $this->registers($request, 'vanzari.editeaza')->get()]);
    }

    public function zStore(Request $request)
    {
        $data = $request->validate([
            'cash_register_id' => 'required|exists:cash_registers,id', 'fiscal_date' => 'required|date|before_or_equal:today', 'z_number' => 'required|integer|min:1',
            'total' => 'required|numeric|min:0', 'cash' => 'nullable|numeric|min:0', 'card' => 'nullable|numeric|min:0', 'other' => 'nullable|numeric|min:0',
        ]);
        $register = $this->register($request, 'vanzari.editeaza', $data['cash_register_id']);
        $result = $this->sales->recordZ($register, $data, $request->user()->id);
        if (! $result['created']) {
            return back()->withInput()->withErrors(['z_number' => "Raportul Z nr. {$data['z_number']} există deja pentru această casă (data fiscală {$result['report']->fiscal_date->format('d.m.Y')}). Nu a fost înregistrat a doua oară."]);
        }
        Audit::log('z.inregistrat', $result['report'], $data, $register->location_id);

        return back()->with('status', 'Raport Z înregistrat.');
    }

    public function importIndex(Request $request)
    {
        $registers = $this->registers($request, 'vanzari.vede')->get();

        return view('admin.sales.import', [
            'registers' => $this->registers($request, 'vanzari.editeaza')->get(),
            'imports' => SalesImport::with('cashRegister')->whereIn('cash_register_id', $registers->pluck('id'))->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    /** Pasul 1: încărcare fișier → mapare coloane. Pasul 2: previzualizare. Pasul 3: confirmare. */
    public function importStep(Request $request)
    {
        $request->validate(['cash_register_id' => 'required', 'kind' => 'required|in:vanzari,z', 'delimiter' => 'nullable|in:;,comma,tab']);
        $register = $this->register($request, 'vanzari.editeaza', $request->input('cash_register_id'));
        $kind = $request->input('kind');
        $delimiter = ['comma' => ',', 'tab' => "\t"][$request->input('delimiter')] ?? ';';
        if ($request->hasFile('file')) {
            $request->validate(['file' => 'file|max:5120|mimes:csv,txt']);
            $token = (string) Str::uuid();
            Storage::disk('local')->put("imports/{$token}.csv", $this->toUtf8($request->file('file')->get()));
            $request->session()->put("import.{$token}", ['register' => $register->id, 'name' => $request->file('file')->getClientOriginalName()]);
        } else {
            $token = (string) $request->input('token');
        }
        $meta = $request->session()->get("import.{$token}");
        abort_unless($meta && $meta['register'] === $register->id && Str::isUuid($token) && Storage::disk('local')->exists("imports/{$token}.csv"), 422, 'Fișierul de import a expirat. Încărcați-l din nou.');
        $csv = Storage::disk('local')->get("imports/{$token}.csv");
        $header = array_map('trim', str_getcsv(strtok($csv, "\r\n") ?: '', $delimiter, '"', ''));
        $fields = $kind === 'z' ? SalesService::Z_FIELDS : SalesService::FIELDS;
        $map = array_filter((array) $request->input('map', []));
        $preview = null;
        if ($map) {
            try {
                if ($request->boolean('confirm')) {
                    if ($kind === 'z') {
                        $preview = $this->sales->importZ($register, $csv, $map, $request->user()->id, false, $delimiter);
                        abort_if((bool) $preview['errors'], 422, implode(' ', $preview['errors']));
                        $msg = "Rapoarte Z: {$preview['new']} noi, {$preview['duplicate']} existente (sărite).";
                    } else {
                        $import = $this->sales->confirm($register, $csv, $map, $request->user()->id, $meta['name'], $delimiter);
                        $msg = "Import confirmat: {$import->lines_new} linii noi, {$import->lines_duplicate} dubluri sărite. Stocul a fost descărcat o singură dată.";
                    }
                    Storage::disk('local')->delete("imports/{$token}.csv");
                    $request->session()->forget("import.{$token}");
                    Audit::log('vanzari.import.'.$kind, null, ['casa' => $register->serial, 'fisier' => $meta['name'], 'rezultat' => $msg], $register->location_id);

                    return redirect()->route($kind === 'z' ? 'admin.z.index' : 'admin.sales.index')->with('status', $msg);
                }
                $preview = $kind === 'z' ? $this->sales->importZ($register, $csv, $map, null, true, $delimiter) : $this->sales->preview($register, $csv, $map, $delimiter);
            } catch (StockException $e) {
                return redirect()->route('admin.sales.index')->withErrors(['_' => $e->getMessage()]);
            }
        }

        return view('admin.sales.map', [
            'register' => $register, 'kind' => $kind, 'token' => $token, 'header' => $header, 'fields' => $fields, 'labels' => self::LABELS,
            'map' => $map ?: $this->guess($fields, $header), 'preview' => $preview, 'delimiter' => $request->input('delimiter', ';'), 'name' => $meta['name'],
        ]);
    }

    private function guess(array $fields, array $header): array
    {
        $hints = ['fiscal_date' => ['data', 'date'], 'receipt_no' => ['bon', 'receipt'], 'line_no' => ['linie', 'line', 'poz'], 'plu' => ['plu', 'cod'], 'quantity' => ['cant', 'qty'],
            'amount' => ['valoare', 'amount', 'total'], 'z_number' => ['z', 'nr'], 'total' => ['total'], 'cash' => ['numerar', 'cash'], 'card' => ['card'], 'other' => ['alte', 'other']];
        $map = [];
        foreach ($fields as $f) {
            foreach ($header as $h) {
                foreach ($hints[$f] as $hint) {
                    if (! isset($map[$f]) && str_contains(Str::lower($h), $hint)) {
                        $map[$f] = $h;
                    }
                }
            }
        }

        return $map;
    }

    private function toUtf8(string $raw): string
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);

        return mb_check_encoding($raw, 'UTF-8') ? $raw : mb_convert_encoding($raw, 'UTF-8', 'Windows-1250');
    }
}
