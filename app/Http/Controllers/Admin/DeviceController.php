<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\Device;
use App\Domain\Sales\Models\DeviceSale;
use App\Domain\Sales\Services\AppPackage;
use App\Domain\Sales\Services\DeviceService;
use App\Domain\Sales\Services\SalesService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Tabletele Android ale caselor de marcat: listă, cod de activare (afișat o singură dată), revocare, pachetul APK. */
class DeviceController extends Controller
{
    private const VIEW = 'dispozitive.vede';
    private const MANAGE = 'dispozitive.administreaza';
    private const APK = 'setari.editeaza'; // doar administratorul, fără restricție de locație

    public function __construct(private DeviceService $devices)
    {
    }

    private function registers(Request $request, string $permission)
    {
        $ids = $request->user()->locationScope($permission);

        return CashRegister::with('location')->when($ids !== null, fn ($q) => $q->whereIn('location_id', $ids ?: [0]))->orderBy('serial');
    }

    private function register(Request $request, $id): CashRegister
    {
        $r = CashRegister::with('location')->findOrFail($id);
        abort_unless($request->user()->allows(self::MANAGE, $r->location_id), 403, 'Nu aveți acces la această casă.');

        return $r;
    }

    public function index(Request $request)
    {
        $visible = $this->registers($request, self::VIEW)->pluck('id');
        $manageable = $this->registers($request, self::MANAGE)->get();

        return view('admin.devices.index', [
            'devices' => Device::with('cashRegister.location')->whereIn('cash_register_id', $visible)->orderByRaw('revoked_at IS NOT NULL')->orderByDesc('last_seen_at')->get(),
            'registers' => $manageable, 'manageable' => $manageable->pluck('id')->all(),
            'review' => DeviceSale::with('cashRegister')->whereIn('cash_register_id', $visible)->where('status', 'de_verificat')->orderByDesc('issued_at')->limit(50)->get(),
            'reviewCount' => DeviceSale::whereIn('cash_register_id', $visible)->where('status', 'de_verificat')->count(),
            'canApk' => $request->user()->allows(self::APK, null, true), 'apk' => AppPackage::info(),
        ]);
    }

    /** Generează codul și îl arată o singură dată: nu se păstrează în clar nici în bază, nici în sesiune. */
    public function code(Request $request)
    {
        $register = $this->register($request, $request->validate(['cash_register_id' => 'required|integer'])['cash_register_id']);
        $generated = $this->devices->generateCode($register, $request->user()->id);
        Audit::log('dispozitiv.cod_generat', $generated['row'], ['casa' => $register->serial, 'expira_la' => $generated['row']->expires_at->toIso8601String()], $register->location_id);
        $payload = AppPackage::provisioningPayload($generated['code']);

        return response()->view('admin.devices.code', [
            'register' => $register, 'code' => $generated['code'], 'expires' => $generated['row']->expires_at,
            'qr' => $payload ? AppPackage::qrSvg($payload) : null, 'server' => rtrim((string) config('app.url'), '/'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function revoke(Request $request, Device $device)
    {
        $register = $this->register($request, $device->cash_register_id);
        $this->devices->revoke($device, $request->user()->id);
        Audit::log('dispozitiv.revocat', $device, ['nume' => $device->name, 'casa' => $register->serial], $register->location_id);

        return back()->with('status', "Dispozitivul „{$device->name}” a fost revocat. Nu mai poate trimite vânzări.");
    }

    /** Reia descărcarea stocului pentru un bon rămas „de verificat” (după ce s-a completat maparea PLU sau stocul). */
    public function reprocess(Request $request, DeviceSale $sale, SalesService $sales)
    {
        $register = $this->register($request, $sale->cash_register_id);
        $sale = $sales->reprocessDeviceSale($sale, $request->user()->id);
        Audit::log('vanzare_tableta.reluata', $sale, ['bon' => $sale->receipt_no, 'stare' => $sale->status], $register->location_id);

        return back()->with('status', $sale->status === 'inregistrata' ? "Bonul {$sale->receipt_no} este acum înregistrat complet." : "Bonul {$sale->receipt_no} rămâne de verificat.");
    }

    public function uploadApk(Request $request)
    {
        abort_unless($request->user()->allows(self::APK, null, true), 403);
        $request->validate(['apk' => 'required|file|max:'.(AppPackage::MAX_BYTES / 1024), 'versiune' => ['required', 'regex:/^[0-9A-Za-z][0-9A-Za-z.\-+_]{0,39}$/']],
            ['apk.uploaded' => 'Fișierul nu a putut fi încărcat (probabil depășește limita de încărcare a serverului).']);
        $file = $request->file('apk');
        if ($error = AppPackage::validate($file->getRealPath())) {
            return back()->withErrors(['apk' => $error]);
        }
        $meta = AppPackage::store($file->getRealPath(), $request->input('versiune'));
        Audit::log('dispozitiv.apk_incarcat', null, ['versiune' => $meta['versiune'], 'marime' => $meta['marime'], 'sha256' => $meta['sha256']]);

        return back()->with('status', 'Pachetul aplicației a fost încărcat. Codurile QR generate de acum înainte îl folosesc pe acesta.');
    }
}
