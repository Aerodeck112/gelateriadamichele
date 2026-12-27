<?php

namespace Tests\Feature;

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Models\Role;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Locations\Models\Location;
use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\Device;
use App\Domain\Sales\Models\DeviceActivationCode;
use App\Domain\Sales\Models\DeviceSale;
use App\Domain\Sales\Models\PluMapping;
use App\Domain\Sales\Models\SalesLine;
use App\Domain\Sales\Models\ZReport;
use App\Domain\Sales\Services\AppPackage;
use App\Domain\Sales\Services\DeviceService;
use App\Domain\Sales\Services\SalesService;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Etapa 9 — serverul pentru tabletele Android. Date sintetice; nicio emitere fiscală nu este simulată. */
class DeviceApiTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;
    private Location $loc;
    private Location $other;
    private Warehouse $shop;
    private Item $gelato;
    private CashRegister $register;
    private CashRegister $otherRegister;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->app->useStoragePath(sys_get_temp_dir().'/gdm-test-storage-'.getmypid());
        $this->stock = app(StockService::class);
        $kg = Unit::create(['code' => 'kg', 'name' => 'kilogram', 'dimension' => 'masa']);
        $this->loc = Location::create(['slug' => 'loc-a', 'name' => 'Locația A']);
        $this->other = Location::create(['slug' => 'loc-b', 'name' => 'Locația B']);
        $this->shop = Warehouse::create(['code' => 'LOCA', 'name' => 'Gestiune A', 'type' => 'vanzare', 'location_id' => $this->loc->id]);
        $shopB = Warehouse::create(['code' => 'LOCB', 'name' => 'Gestiune B', 'type' => 'vanzare', 'location_id' => $this->other->id]);
        $this->gelato = Item::create(['sku' => 'PF-1', 'name' => 'Gelato fistic', 'type' => 'produs_finit', 'base_unit_id' => $kg->id]);
        $rec = StockDocument::create(['type' => 'receptie', 'number' => StockService::nextNumber('T'), 'warehouse_id' => $this->shop->id, 'doc_date' => today()]);
        $rec->lines()->create(['item_id' => $this->gelato->id, 'unit_id' => $kg->id, 'quantity' => 2, 'base_quantity' => 2, 'unit_cost' => 20, 'lot_code' => 'L-1', 'expires_on' => '2027-06-30']);
        $this->stock->confirm($rec);
        $this->register = CashRegister::create(['location_id' => $this->loc->id, 'warehouse_id' => $this->shop->id, 'serial' => 'DP25-A', 'model' => 'Datecs DP-25']);
        $this->otherRegister = CashRegister::create(['location_id' => $this->other->id, 'warehouse_id' => $shopB->id, 'serial' => 'DP25-B']);
        PluMapping::create(['cash_register_id' => $this->register->id, 'plu' => '101', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => '0.1',
            'display_name' => 'Cupă fistic', 'price' => '12.00', 'vat_group' => 'B', 'category' => 'Înghețată', 'color' => '#7D8F5A']);
    }

    protected function tearDown(): void
    {
        @unlink(AppPackage::path());
        @unlink(AppPackage::path().'.json');
        parent::tearDown();
    }

    private function user(string $role, ?int $locationId = null): User
    {
        $u = User::factory()->create(['active' => true]);
        $u->roles()->attach(Role::where('code', $role)->value('id'), ['location_id' => $locationId]);

        return $u;
    }

    /** @return array{0: Device, 1: string} */
    private function device(?CashRegister $register = null): array
    {
        $svc = app(DeviceService::class);
        $code = $svc->generateCode($register ?? $this->register, null)['code'];
        $r = $svc->activate($code, 'Tabletă test', 'Xiaomi Pad', '1.0.0');

        return [$r['device'], $r['token']];
    }

    private function api(string $token): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function sale(array $over = []): array
    {
        return $over + [
            'uuid' => (string) Str::uuid(), 'numar_bon' => '0000123', 'emis_la' => '2027-01-15T12:30:00+02:00',
            'linii' => [['plu' => '101', 'cantitate' => '2', 'pret_unitar_bani' => 1200], ['plu' => '101', 'cantitate' => '1.000', 'pret_unitar_bani' => 1200]],
            'plati' => [['cod' => 'numerar', 'suma_bani' => 2000], ['cod' => 'card', 'suma_bani' => 1600]], 'total_bani' => 3600,
        ];
    }

    public function test_activation_issues_token_once_and_refuses_reuse_wrong_and_expired_codes(): void
    {
        $svc = app(DeviceService::class);
        $code = $svc->generateCode($this->register, null)['code'];
        $this->assertMatchesRegularExpression('/^\d{8}$/', $code);
        $this->assertDatabaseMissing('device_activation_codes', ['code_hash' => $code]);
        $this->assertNotSame(hash('sha256', $code), DeviceActivationCode::first()->code_hash); // amprentă cu cheie, nu hash simplu

        $wrong = $code === '00000000' ? '00000001' : '00000000';
        $this->postJson('/api/dispozitiv/activare', ['cod' => $wrong, 'nume' => 'X'])->assertStatus(422)->assertJsonStructure(['mesaj']);

        $res = $this->postJson('/api/dispozitiv/activare', ['cod' => substr($code, 0, 4).' '.substr($code, 4), 'nume' => 'Tabletă Piață', 'model' => 'Xiaomi Pad', 'versiune_app' => '1.0.0'])
            ->assertStatus(201)->assertJsonPath('casa.nume', 'DP25-A')->assertJsonPath('locatie.nume', 'Locația A')->assertJsonPath('dispozitiv.nume', 'Tabletă Piață');
        $token = $res->json('token');
        $this->assertSame(64, strlen($token));
        $device = Device::firstOrFail();
        $this->assertSame(hash('sha256', $token), $device->token_hash);
        $this->assertSame($this->register->id, $device->cash_register_id);
        $this->assertNotNull(DeviceActivationCode::first()->used_at);
        $this->assertSame('dispozitiv.activat', AuditLog::latest('id')->first()->action);
        $this->assertStringNotContainsString($token, (string) json_encode(AuditLog::all()));
        $this->assertStringNotContainsString($code, (string) json_encode(AuditLog::all()));

        // Refolosirea și codul expirat primesc același răspuns generic.
        $reuse = $this->postJson('/api/dispozitiv/activare', ['cod' => $code, 'nume' => 'Altă tabletă'])->assertStatus(422);
        $expired = $svc->generateCode($this->register, null);
        $expired['row']->update(['expires_at' => now()->subSecond()]);
        $this->postJson('/api/dispozitiv/activare', ['cod' => $expired['code'], 'nume' => 'Târziu'])->assertStatus(422)->assertExactJson($reuse->json());
        $this->assertSame(1, Device::count());

        // Un cod nou anulează codul nefolosit anterior al aceleiași case.
        $first = $svc->generateCode($this->register, null)['code'];
        $svc->generateCode($this->register, null);
        $this->assertNull($svc->activate($first, 'X', null, null));
    }

    public function test_activation_is_throttled(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/dispozitiv/activare', ['cod' => '1234567'.$i, 'nume' => 'X'])->assertStatus(422);
        }
        $this->postJson('/api/dispozitiv/activare', ['cod' => '12345678', 'nume' => 'X'])->assertStatus(429)->assertJsonStructure(['mesaj']);
    }

    public function test_token_is_required_and_revoked_device_is_refused_everywhere(): void
    {
        $this->getJson('/api/dispozitiv/catalog')->assertStatus(401)->assertJsonPath('revocat', false);
        $this->api(str_repeat('x', 64))->getJson('/api/dispozitiv/catalog')->assertStatus(401)->assertJsonPath('revocat', false);
        [$device, $token] = $this->device();
        $this->api($token)->getJson('/api/dispozitiv/catalog')->assertOk();
        $this->api($token)->postJson('/api/dispozitiv/puls', ['versiune_app' => '1.0.1', 'imprimanta' => ['conectata' => true, 'stare' => 'OK'], 'baterie' => 87])
            ->assertOk()->assertJsonPath('revocat', false)->assertJsonPath('aplicatie', null)
            ->assertJsonPath('catalog_versiune', app(DeviceService::class)->catalog($this->register)['versiune']);
        $device->refresh();
        $this->assertSame('1.0.1', $device->app_version);
        $this->assertTrue($device->last_status['imprimanta']['conectata']);
        $this->assertSame(87, $device->last_status['baterie']);

        app(DeviceService::class)->revoke($device, null);
        $this->api($token)->getJson('/api/dispozitiv/catalog')->assertStatus(401)->assertJsonPath('revocat', true);
        $this->api($token)->postJson('/api/dispozitiv/puls', ['versiune_app' => '1.0.1', 'imprimanta' => ['conectata' => true]])->assertStatus(401)->assertJsonPath('revocat', true);
        $this->api($token)->postJson('/api/dispozitiv/vanzari', $this->sale())->assertStatus(401)->assertJsonPath('revocat', true);
        $this->api($token)->postJson('/api/dispozitiv/rapoarte-z', ['numar_z' => 1, 'data' => '2027-01-15', 'total_bani' => 0, 'pe_grupe' => [], 'bonuri' => 0])->assertStatus(401)->assertJsonPath('revocat', true);
        $this->assertSame(0, DeviceSale::count());
    }

    public function test_catalogue_contains_only_this_registers_active_complete_plus(): void
    {
        PluMapping::create(['cash_register_id' => $this->otherRegister->id, 'plu' => '900', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => 1, 'price' => '5.00', 'vat_group' => 'A']);
        PluMapping::create(['cash_register_id' => $this->register->id, 'plu' => '102', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => 1, 'price' => '7.00', 'vat_group' => 'A', 'active' => false]);
        PluMapping::create(['cash_register_id' => $this->register->id, 'plu' => '103', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => 1]); // fără preț
        PluMapping::create(['cash_register_id' => null, 'plu' => '200', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => 1, 'price' => '9.50', 'vat_group' => 'A', 'sort' => 5]);
        PluMapping::create(['cash_register_id' => null, 'plu' => '101', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => 1, 'price' => '99.00', 'vat_group' => 'A']); // înlocuită de maparea casei
        [, $token] = $this->device();
        $res = $this->api($token)->getJson('/api/dispozitiv/catalog')->assertOk()
            ->assertJsonPath('casa.id', $this->register->id)->assertJsonPath('locatie.nume', 'Locația A')
            ->assertJsonPath('plati', [['cod' => 'numerar', 'nume' => 'Numerar'], ['cod' => 'card', 'nume' => 'Card']]);
        $this->assertSame([
            ['plu' => '101', 'nume' => 'Cupă fistic', 'pret_bani' => 1200, 'grupa_tva' => 'B', 'categorie' => 'Înghețată', 'culoare' => '#7D8F5A'],
            ['plu' => '200', 'nume' => 'Gelato fistic', 'pret_bani' => 950, 'grupa_tva' => 'A', 'categorie' => null, 'culoare' => null],
        ], $res->json('produse'));
        $version = $res->json('versiune');
        PluMapping::where('plu', '200')->update(['price' => '10.00']);
        $this->assertNotSame($version, $this->api($token)->getJson('/api/dispozitiv/catalog')->json('versiune'));

        [, $tokenB] = $this->device($this->otherRegister);
        $this->assertEqualsCanonicalizing(['101', '200', '900'], array_column($this->api($tokenB)->getJson('/api/dispozitiv/catalog')->json('produse'), 'plu'));
        $this->assertSame(9900, collect($this->api($tokenB)->getJson('/api/dispozitiv/catalog')->json('produse'))->firstWhere('plu', '101')['pret_bani']);
    }

    public function test_sale_posted_twice_is_stored_once_and_stock_is_deducted_once(): void
    {
        [$device, $token] = $this->device();
        $sale = $this->sale();
        $first = $this->api($token)->postJson('/api/dispozitiv/vanzari', $sale)->assertStatus(201)
            ->assertJsonPath('stare', 'inregistrata')->assertJsonPath('duplicat', false)->assertJsonPath('avertismente', [])->assertJsonPath('total_bani', 3600)->assertJsonPath('data_fiscala', '2027-01-15');
        $this->assertSame('1.700000', $this->stock->balance($this->shop->id, $this->gelato->id));

        $again = $this->api($token)->postJson('/api/dispozitiv/vanzari', $sale)->assertStatus(200)->assertJsonPath('duplicat', true);
        $this->assertSame(collect($first->json())->except('duplicat')->all(), collect($again->json())->except('duplicat')->all());
        $this->assertSame(1, DeviceSale::count());
        $this->assertSame(2, SalesLine::count());
        $this->assertSame(1, StockDocument::where('type', 'vanzare')->count());
        $this->assertSame('1.700000', $this->stock->balance($this->shop->id, $this->gelato->id));
        $this->assertSame($this->stock->ledgerBalance($this->shop->id, $this->gelato->id), $this->stock->balance($this->shop->id, $this->gelato->id));
        $row = DeviceSale::first();
        $this->assertSame([$device->id, '36.00', '20.00', '16.00'], [$row->device_id, $row->total, $row->cash, $row->card]);
        $this->assertSame(['24.00', '12.00'], SalesLine::orderBy('line_no')->pluck('amount')->all());

        // Același uuid cu alt conținut este refuzat, fără efecte.
        $this->api($token)->postJson('/api/dispozitiv/vanzari', ['total_bani' => 1] + $sale)->assertStatus(409);
        // Importul CSV al acelorași bonuri nu mai scade stocul a doua oară (aceeași cheie naturală).
        $csv = "Data,Bon,Linie,PLU,Cant,Valoare\n2027-01-15,0000123,1,101,2,24.00\n2027-01-15,0000123,2,101,1,12.00\n";
        $import = app(SalesService::class)->confirm($this->register, $csv, ['fiscal_date' => 'Data', 'receipt_no' => 'Bon', 'line_no' => 'Linie', 'plu' => 'PLU', 'quantity' => 'Cant', 'amount' => 'Valoare']);
        $this->assertSame(0, $import->lines_new);
        $this->assertSame('1.700000', $this->stock->balance($this->shop->id, $this->gelato->id));

        // Date invalide: 422 cu mesaje în română, nimic înregistrat.
        $this->api($token)->postJson('/api/dispozitiv/vanzari', ['uuid' => 'nu', 'linii' => []])->assertStatus(422)->assertJsonStructure(['mesaj', 'erori' => ['uuid', 'linii', 'numar_bon']]);
        $this->assertSame(1, DeviceSale::count());
    }

    public function test_sale_with_unknown_plu_or_missing_stock_is_kept_for_review_and_can_be_reprocessed(): void
    {
        [, $token] = $this->device();
        $sale = $this->sale(['numar_bon' => '0000200', 'linii' => [['plu' => '101', 'cantitate' => '1', 'pret_unitar_bani' => 1200], ['plu' => '555', 'cantitate' => '1', 'pret_unitar_bani' => 800]],
            'plati' => [['cod' => 'card', 'suma_bani' => 2000]], 'total_bani' => 2000]);
        $res = $this->api($token)->postJson('/api/dispozitiv/vanzari', $sale)->assertStatus(201)->assertJsonPath('stare', 'de_verificat')->assertJsonPath('avertismente.0.cod', 'plu_necunoscut')->assertJsonPath('avertismente.0.linie', 2);
        $this->assertSame(2, SalesLine::count());
        $this->assertNull(SalesLine::where('plu', '555')->value('item_id'));
        $this->assertSame('1.900000', $this->stock->balance($this->shop->id, $this->gelato->id)); // linia cunoscută a scăzut stocul

        // După completarea mapării, reluarea descarcă doar linia rămasă, o singură dată.
        PluMapping::create(['cash_register_id' => $this->register->id, 'plu' => '555', 'item_id' => $this->gelato->id, 'base_quantity_per_unit' => '0.2']);
        $admin = $this->user('manager', $this->loc->id);
        $this->actingAs($admin)->post('/admin/dispozitive/vanzari/'.$res->json('id').'/reia')->assertRedirect();
        $this->actingAs($admin)->post('/admin/dispozitive/vanzari/'.$res->json('id').'/reia')->assertRedirect();
        $this->assertSame('inregistrata', DeviceSale::first()->status);
        $this->assertSame('1.700000', $this->stock->balance($this->shop->id, $this->gelato->id));

        // Stoc insuficient: bonul se păstrează, stocul nu devine negativ.
        $big = $this->sale(['numar_bon' => '0000201', 'linii' => [['plu' => '101', 'cantitate' => '50', 'pret_unitar_bani' => 1200]], 'plati' => [['cod' => 'numerar', 'suma_bani' => 60000]], 'total_bani' => 60000]);
        $this->api($token)->postJson('/api/dispozitiv/vanzari', $big)->assertStatus(201)->assertJsonPath('stare', 'de_verificat')->assertJsonPath('avertismente.0.cod', 'stoc_insuficient');
        $this->assertSame('1.700000', $this->stock->balance($this->shop->id, $this->gelato->id));
        $this->assertSame(2, DeviceSale::count());

        // Totaluri care nu se leagă: păstrat, semnalat.
        $odd = $this->sale(['numar_bon' => '0000202', 'total_bani' => 3700]);
        $codes = array_column($this->api($token)->postJson('/api/dispozitiv/vanzari', $odd)->assertStatus(201)->json('avertismente'), 'cod');
        $this->assertSame(['total_diferit', 'plati_diferite'], $codes);
    }

    public function test_z_report_is_idempotent_per_register_and_number(): void
    {
        [$device, $token] = $this->device();
        $z = ['numar_z' => 42, 'data' => '2027-01-15', 'total_bani' => 6000, 'pe_grupe' => [['grupa_tva' => 'B', 'total_bani' => 6000]], 'bonuri' => 3, 'numerar_bani' => 3600, 'card_bani' => 2400];
        $this->api($token)->postJson('/api/dispozitiv/rapoarte-z', $z)->assertStatus(201)->assertJsonPath('duplicat', false)->assertJsonPath('total_bani', 6000);
        $this->api($token)->postJson('/api/dispozitiv/rapoarte-z', $z)->assertStatus(200)->assertJsonPath('duplicat', true)->assertJsonPath('difera', false);
        $this->api($token)->postJson('/api/dispozitiv/rapoarte-z', ['total_bani' => 1] + $z)->assertStatus(200)->assertJsonPath('difera', true)->assertJsonPath('total_bani', 6000);
        $this->assertSame(1, ZReport::count());
        $row = ZReport::first();
        $this->assertSame([$this->register->id, 42, '60.00', '36.00', '24.00', 'tableta', 3, $device->id], [$row->cash_register_id, $row->z_number, $row->total, $row->cash, $row->card, $row->source, $row->receipts_count, $row->device_id]);
        $this->assertSame([['grupa_tva' => 'B', 'total_bani' => 6000]], $row->vat_breakdown);

        // Același număr Z pe altă casă este un raport diferit.
        [, $tokenB] = $this->device($this->otherRegister);
        $this->api($tokenB)->postJson('/api/dispozitiv/rapoarte-z', $z)->assertStatus(201);
        $this->assertSame(2, ZReport::count());
        $this->api($token)->postJson('/api/dispozitiv/rapoarte-z', ['numar_z' => 0])->assertStatus(422);
    }

    public function test_admin_generates_code_and_revokes_only_with_permission_on_the_location(): void
    {
        [$device] = $this->device();
        $payload = ['cash_register_id' => $this->register->id];

        $this->post('/admin/dispozitive/cod', $payload)->assertRedirect('/admin/autentificare');
        // Operatorul de locație vede lista, dar nu administrează.
        $operator = $this->user('operator_locatie', $this->loc->id);
        $this->actingAs($operator)->get('/admin/dispozitive')->assertOk()->assertSee('Tabletă test')->assertDontSee('Generează cod de activare')->assertDontSee('Încarcă APK');
        $this->actingAs($operator)->post('/admin/dispozitive/cod', $payload)->assertForbidden();
        $this->actingAs($operator)->post("/admin/dispozitive/{$device->id}/revoca")->assertForbidden();
        // Managerul altei locații nu vede și nu poate atinge casa acestei locații.
        $foreign = $this->user('manager', $this->other->id);
        $this->actingAs($foreign)->get('/admin/dispozitive')->assertOk()->assertDontSee('Tabletă test');
        $this->actingAs($foreign)->post('/admin/dispozitive/cod', $payload)->assertForbidden();
        $this->actingAs($foreign)->post("/admin/dispozitive/{$device->id}/revoca")->assertForbidden();
        $this->assertSame(0, DeviceActivationCode::whereNull('used_at')->count());
        $this->assertNull($device->fresh()->revoked_at);

        // Managerul locației: codul apare o singură dată, grupat 4-4; fără APK nu există QR.
        $manager = $this->user('manager', $this->loc->id);
        $page = $this->actingAs($manager)->post('/admin/dispozitive/cod', $payload)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('nu este încărcat pachetul aplicației')->assertDontSee('<svg', false);
        $this->assertSame(1, preg_match('/>(\d{4}) (\d{4})</', $page->getContent(), $m));
        $this->assertSame('dispozitiv.cod_generat', AuditLog::latest('id')->first()->action);
        $this->assertStringNotContainsString($m[1].$m[2], (string) json_encode(AuditLog::all()));
        $this->assertNotNull(app(DeviceService::class)->activate($m[1].$m[2], 'A doua tabletă', null, null));

        $this->actingAs($manager)->post("/admin/dispozitive/{$device->id}/revoca")->assertRedirect();
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame('dispozitiv.revocat', AuditLog::latest('id')->first()->action);
        $this->actingAs($manager)->get('/admin/dispozitive')->assertOk()->assertSee('revocat');
    }

    public function test_apk_upload_is_admin_only_validated_and_drives_the_provisioning_qr(): void
    {
        $this->get('/aplicatie/gdm-casa.apk')->assertNotFound();
        $apk = tempnam(sys_get_temp_dir(), 'apk');
        $zip = new \ZipArchive;
        $zip->open($apk, \ZipArchive::OVERWRITE);
        $zip->addFromString('AndroidManifest.xml', 'manifest de test');
        $zip->addFromString('classes.dex', 'dex de test');
        $zip->close();
        $upload = fn () => new UploadedFile($apk, 'gdm-casa.apk', 'application/vnd.android.package-archive', null, true);

        $manager = $this->user('manager');
        $this->actingAs($manager)->post('/admin/dispozitive/apk', ['apk' => $upload(), 'versiune' => '1.0.0'])->assertForbidden();
        $admin = $this->user('administrator');
        $admin->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin)->withSession(['2fa_passed' => true]);
        $fake = UploadedFile::fake()->createWithContent('fals.apk', 'acesta nu este un apk');
        $r = $this->post('/admin/dispozitive/apk', ['apk' => $fake, 'versiune' => '1.0.0']);
        $r->assertSessionHasErrors('apk');
        $this->assertNull(AppPackage::info());

        $this->post('/admin/dispozitive/apk', ['apk' => $upload(), 'versiune' => '1.0.0'])->assertSessionHasNoErrors();
        $info = AppPackage::info();
        $this->assertSame(hash_file('sha256', $apk), $info['sha256']);
        $this->assertSame('1.0.0', $info['versiune']);
        $this->assertSame('dispozitiv.apk_incarcat', AuditLog::latest('id')->first()->action);
        auth()->logout();
        $this->get('/aplicatie/gdm-casa.apk')->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');

        // Conținutul QR-ului de provizionare.
        $payload = json_decode(AppPackage::provisioningPayload('12345678'), true);
        $this->assertSame('ro.gelateriadamichele.casa/.AdminReceiver', $payload['android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME']);
        $this->assertSame(rtrim(config('app.url'), '/').'/aplicatie/gdm-casa.apk', $payload['android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION']);
        $checksum = $payload['android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_CHECKSUM'];
        $this->assertSame(hash_file('sha256', $apk, true), base64_decode(strtr($checksum, '-_', '+/')));
        $this->assertDoesNotMatchRegularExpression('/[+\/=]/', $checksum);
        $this->assertFalse($payload['android.app.extra.PROVISIONING_LEAVE_ALL_SYSTEM_APPS_ENABLED']);
        $this->assertSame(['server' => rtrim(config('app.url'), '/'), 'cod' => '12345678'], $payload['android.app.extra.PROVISIONING_ADMIN_EXTRAS_BUNDLE']);

        $this->actingAs($this->user('manager', $this->loc->id))->post('/admin/dispozitive/cod', ['cash_register_id' => $this->register->id])
            ->assertOk()->assertSee('<svg', false)->assertSee('6 ori');
        [, $token] = $this->device();
        $this->api($token)->postJson('/api/dispozitiv/puls', ['versiune_app' => '1.0.0', 'imprimanta' => ['conectata' => false, 'stare' => null], 'baterie' => null])
            ->assertOk()->assertJsonPath('aplicatie.versiune', '1.0.0')->assertJsonPath('aplicatie.sha256', $info['sha256']);
        @unlink($apk);
    }
}
