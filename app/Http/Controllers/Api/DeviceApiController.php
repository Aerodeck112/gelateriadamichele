<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\Audit;
use App\Domain\Sales\Models\Device;
use App\Domain\Sales\Models\DeviceSale;
use App\Domain\Sales\Services\AppPackage;
use App\Domain\Sales\Services\DeviceService;
use App\Domain\Sales\Services\SalesService;
use App\Http\Controllers\Controller;
use App\Support\Dec;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * API-ul tabletelor Android (/api/dispozitiv). Contractul este descris în docs/api-dispozitive.md.
 * Serverul doar consemnează ce raportează aparatul fiscal; nu emite și nu simulează documente fiscale.
 */
class DeviceApiController extends Controller
{
    private const MESSAGES = [
        'required' => 'Câmpul „:attribute” este obligatoriu.', 'present' => 'Câmpul „:attribute” este obligatoriu.',
        'string' => 'Câmpul „:attribute” trebuie să fie text.', 'integer' => 'Câmpul „:attribute” trebuie să fie număr întreg.',
        'boolean' => 'Câmpul „:attribute” trebuie să fie adevărat sau fals.', 'array' => 'Câmpul „:attribute” trebuie să fie o listă.',
        'uuid' => 'Câmpul „:attribute” trebuie să fie un UUID.', 'date' => 'Câmpul „:attribute” nu este o dată validă.',
        'date_format' => 'Câmpul „:attribute” nu are formatul :format.', 'in' => 'Câmpul „:attribute” are o valoare nepermisă.',
        'regex' => 'Câmpul „:attribute” are un format nepermis.', 'min' => 'Câmpul „:attribute” este sub valoarea minimă (:min).',
        'max' => 'Câmpul „:attribute” depășește valoarea maximă (:max).', 'digits' => 'Câmpul „:attribute” trebuie să aibă :digits cifre.',
        'distinct' => 'Câmpul „:attribute” se repetă.',
    ];

    public function __construct(private DeviceService $devices, private SalesService $sales)
    {
    }

    private function validated(Request $request, array $rules): array
    {
        $v = Validator::make($request->json()->all(), $rules, self::MESSAGES);
        if ($v->fails()) {
            throw new ValidationException($v);
        }

        return $v->validated();
    }

    private function device(Request $request): Device
    {
        return $request->attributes->get('dispozitiv');
    }

    public function activate(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'cod' => 'required|string|max:20', 'nume' => 'required|string|max:80', 'model' => 'nullable|string|max:120', 'versiune_app' => 'nullable|string|max:40',
        ]);
        $result = $this->devices->activate($data['cod'], $data['nume'], $data['model'] ?? null, $data['versiune_app'] ?? null);
        if (! $result) {
            return response()->json(['mesaj' => 'Codul de activare nu este valid sau a expirat. Generați un cod nou din panou.'], 422);
        }
        $device = $result['device'];
        $register = $device->cashRegister()->with('location')->first();
        Audit::log('dispozitiv.activat', $device, ['nume' => $device->name, 'model' => $device->model, 'casa' => $register->serial], $register->location_id);

        return response()->json([
            'token' => $result['token'],
            'dispozitiv' => ['id' => $device->id, 'nume' => $device->name],
            'casa' => ['id' => $register->id, 'nume' => $register->serial],
            'locatie' => ['id' => $register->location->id, 'nume' => $register->location->name],
        ], 201);
    }

    public function catalog(Request $request): JsonResponse
    {
        return response()->json($this->devices->catalog($this->device($request)->cashRegister));
    }

    public function sale(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'uuid' => 'required|uuid', 'numar_bon' => ['required', 'regex:/^[0-9A-Za-z\-\/]{1,40}$/'], 'emis_la' => 'required|date',
            'linii' => 'required|array|min:1|max:200', 'linii.*.plu' => 'required|string|max:40',
            'linii.*.cantitate' => ['required', 'regex:/^\d{1,9}(\.\d{1,6})?$/'], 'linii.*.pret_unitar_bani' => 'required|integer|min:0|max:100000000',
            'plati' => 'present|array|max:10', 'plati.*.cod' => 'required|in:'.implode(',', array_keys(DeviceService::PAYMENTS)),
            'plati.*.suma_bani' => 'required|integer|min:0|max:1000000000', 'total_bani' => 'required|integer|min:0|max:1000000000',
        ]);
        foreach ($data['linii'] as $i => $l) {
            if (Dec::cmp($l['cantitate'], 0) <= 0) {
                throw ValidationException::withMessages(["linii.$i.cantitate" => 'Cantitatea trebuie să fie mai mare decât zero.']);
            }
        }
        $device = $this->device($request);
        $result = $this->sales->recordDeviceSale($device->cashRegister, [
            'uuid' => strtolower($data['uuid']), 'receipt_no' => (string) $data['numar_bon'],
            'issued_at' => Carbon::parse($data['emis_la'])->setTimezone(config('app.timezone')), 'total_bani' => (int) $data['total_bani'],
            'lines' => array_map(fn ($l) => ['plu' => (string) $l['plu'], 'quantity' => Dec::qty($l['cantitate']), 'unit_price_bani' => (int) $l['pret_unitar_bani']], array_values($data['linii'])),
            'payments' => array_map(fn ($p) => ['code' => $p['cod'], 'amount_bani' => (int) $p['suma_bani']], array_values($data['plati'])),
        ], $device);
        if ($result['conflict']) {
            return response()->json(['mesaj' => 'Acest uuid a fost deja folosit pentru un alt bon. Vânzarea nu a fost înregistrată a doua oară.'], 409);
        }

        return response()->json($this->saleBody($result['sale'], ! $result['created']), $result['created'] ? 201 : 200);
    }

    private function saleBody(DeviceSale $sale, bool $duplicate): array
    {
        return [
            'id' => $sale->id, 'uuid' => $sale->uuid, 'numar_bon' => $sale->receipt_no, 'data_fiscala' => $sale->fiscal_date->format('Y-m-d'),
            'total_bani' => Dec::toBani($sale->total), 'stare' => $sale->status, 'avertismente' => $sale->warnings ?? [], 'duplicat' => $duplicate,
        ];
    }

    public function zReport(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'numar_z' => 'required|integer|min:1|max:4000000000', 'data' => 'required|date_format:Y-m-d', 'total_bani' => 'required|integer|min:0|max:100000000000',
            'pe_grupe' => 'present|array|max:10', 'pe_grupe.*.grupa_tva' => 'required|distinct|in:'.implode(',', DeviceService::VAT_GROUPS),
            'pe_grupe.*.total_bani' => 'required|integer|min:0|max:100000000000', 'bonuri' => 'required|integer|min:0|max:1000000',
            'numerar_bani' => 'nullable|integer|min:0|max:100000000000', 'card_bani' => 'nullable|integer|min:0|max:100000000000',
        ]);
        $device = $this->device($request);
        $register = $device->cashRegister;
        $result = $this->sales->recordZ($register, [
            'fiscal_date' => $data['data'], 'z_number' => (int) $data['numar_z'], 'total' => Dec::fromBani($data['total_bani']),
            'cash' => Dec::fromBani($data['numerar_bani'] ?? 0), 'card' => Dec::fromBani($data['card_bani'] ?? 0),
            'vat_breakdown' => array_map(fn ($g) => ['grupa_tva' => $g['grupa_tva'], 'total_bani' => (int) $g['total_bani']], array_values($data['pe_grupe'])),
            'receipts_count' => (int) $data['bonuri'], 'device_id' => $device->id,
        ], null, 'tableta');
        $z = $result['report'];
        if ($result['created']) {
            Audit::log('z.inregistrat', $z, ['sursa' => 'tableta', 'dispozitiv' => $device->name, 'numar_z' => $z->z_number, 'total' => $z->total], $register->location_id);
        }

        return response()->json([
            'id' => $z->id, 'numar_z' => (int) $z->z_number, 'data' => $z->fiscal_date->format('Y-m-d'), 'total_bani' => Dec::toBani($z->total),
            'duplicat' => ! $result['created'], 'difera' => ! $result['created'] && Dec::toBani($z->total) !== (int) $data['total_bani'],
        ], $result['created'] ? 201 : 200);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'versiune_app' => 'required|string|max:40', 'imprimanta' => 'required|array', 'imprimanta.conectata' => 'required|boolean',
            'imprimanta.stare' => 'nullable|string|max:200', 'baterie' => 'nullable|integer|min:0|max:100',
        ]);
        $device = $this->device($request);
        $device->forceFill(['app_version' => $data['versiune_app'], 'last_seen_at' => now(), 'last_status' => [
            'imprimanta' => ['conectata' => (bool) $data['imprimanta']['conectata'], 'stare' => $data['imprimanta']['stare'] ?? null], 'baterie' => $data['baterie'] ?? null,
        ]])->saveQuietly();
        $apk = AppPackage::info();

        return response()->json([
            'catalog_versiune' => $this->devices->catalog($device->cashRegister)['versiune'], 'revocat' => false, 'ora_server' => now()->toIso8601String(),
            'aplicatie' => $apk ? ['versiune' => $apk['versiune'], 'sha256' => $apk['sha256'], 'url' => AppPackage::url()] : null,
        ]);
    }

    public function apk()
    {
        abort_unless(AppPackage::info(), 404);

        return response()->file(AppPackage::path(), ['Content-Type' => 'application/vnd.android.package-archive', 'Content-Disposition' => 'attachment; filename="'.AppPackage::FILE.'"', 'Cache-Control' => 'no-cache']);
    }
}
