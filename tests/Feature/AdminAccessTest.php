<?php

namespace Tests\Feature;

use App\Domain\Access\Models\Role;
use App\Domain\Access\Totp;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockDocument;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Locations\Models\Location;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function user(string $role, ?int $locationId = null): User
    {
        $u = User::factory()->create(['active' => true]);
        $u->roles()->attach(Role::where('code', $role)->value('id'), ['location_id' => $locationId]);

        return $u;
    }

    public function test_guest_is_redirected_and_login_is_throttled(): void
    {
        $this->get('/admin')->assertRedirect('/admin/autentificare');
        $u = $this->user('manager');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/autentificare', ['email' => $u->email, 'password' => 'gresit'])->assertSessionHasErrors('email');
        }
        $this->post('/admin/autentificare', ['email' => $u->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_administrator_must_enable_and_pass_two_factor(): void
    {
        $admin = $this->user('administrator');
        $this->post('/admin/autentificare', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/2fa/activare');
        $this->get('/admin/2fa/activare')->assertOk();
        $secret = session('2fa_setup_secret');
        $this->post('/admin/2fa/activare', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/admin/2fa/activare', ['code' => Totp::code($secret, intdiv(time(), 30))])->assertOk()->assertSee('Coduri de recuperare');
        $this->get('/admin')->assertOk();

        // Sesiune nouă: parola singură nu mai ajunge.
        $this->post('/admin/iesire');
        $this->post('/admin/autentificare', ['email' => $admin->email, 'password' => 'password']);
        $this->get('/admin')->assertRedirect('/admin/2fa');
        // Același cod (același pas de timp) nu poate fi refolosit.
        $this->post('/admin/2fa', ['code' => Totp::code($secret, intdiv(time(), 30))])->assertSessionHasErrors('code');
        $this->post('/admin/2fa', ['code' => Totp::code($secret, intdiv(time(), 30) + 1)])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
    }

    public function test_every_admin_screen_renders_for_a_manager(): void
    {
        $this->actingAs($this->user('manager'));
        $loc = Location::create(['slug' => 'l1', 'name' => 'L1']);
        $paths = ['', 'stoc', 'documente', 'documente/nou?type=receptie', 'documente/nou?type=transfer', 'rapoarte', 'rapoarte?raport=stoc', 'rapoarte?raport=marja', 'rapoarte?raport=diferente',
            'retete', 'productie', 'rapoarte-z', 'import-vanzari', 'dispozitive', 'cereri', 'utilizatori', 'roluri', 'istoric', 'disponibilitate', "locatii/{$loc->id}/program"];
        foreach (array_keys(\App\Admin\Resources::all()) as $r) {
            $paths[] = "n/$r";
            $paths[] = "n/$r/adauga";
        }
        foreach ($paths as $p) {
            $this->get('/admin/'.$p)->assertOk();
        }
        foreach (array_keys(\App\Domain\Inventory\Services\ReportService::REPORTS) as $r) {
            $this->get("/admin/rapoarte?raport=$r&format=csv")->assertOk();
        }
        $this->get('/admin/rapoarte?raport=stoc&format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_permissions_are_enforced_on_server_including_export_and_other_locations(): void
    {
        $a = Location::create(['slug' => 'a', 'name' => 'A']);
        $b = Location::create(['slug' => 'b', 'name' => 'B']);
        $kg = Unit::create(['code' => 'kg', 'name' => 'kg', 'dimension' => 'masa']);
        $whA = Warehouse::create(['code' => 'A', 'name' => 'A', 'type' => 'vanzare', 'location_id' => $a->id]);
        $whB = Warehouse::create(['code' => 'B', 'name' => 'B', 'type' => 'vanzare', 'location_id' => $b->id]);
        $lab = Warehouse::create(['code' => 'LAB', 'name' => 'Lab', 'type' => 'laborator']);
        $item = Item::create(['sku' => 'X', 'name' => 'X', 'type' => 'produs_finit', 'base_unit_id' => $kg->id]);
        $mk = function (Warehouse $w) use ($item, $kg) {
            $d = StockDocument::create(['type' => 'receptie', 'number' => StockService::nextNumber('T'), 'warehouse_id' => $w->id, 'doc_date' => today()]);
            $d->lines()->create(['item_id' => $item->id, 'unit_id' => $kg->id, 'quantity' => 1, 'base_quantity' => 1, 'unit_cost' => 1, 'lot_code' => 'L'.$w->id]);

            return $d;
        };
        [$docA, $docB, $docLab] = [$mk($whA), $mk($whB), $mk($lab)];

        $operator = $this->user('operator_locatie', $a->id);
        $this->actingAs($operator);
        $this->get("/admin/documente/{$docA->id}")->assertOk();
        // Acces direct prin ID la altă locație și la laborator: refuzat.
        $this->get("/admin/documente/{$docB->id}")->assertForbidden();
        $this->get("/admin/documente/{$docLab->id}")->assertForbidden();
        $this->post("/admin/documente/{$docB->id}/confirma")->assertForbidden();
        $this->assertSame('ciorna', $docB->fresh()->status);
        $this->post("/admin/documente/{$docA->id}/confirma")->assertRedirect();
        $this->assertSame('confirmat', $docA->fresh()->status);
        $this->get('/admin/documente')->assertOk()->assertSee($docA->number)->assertDontSee($docB->number);
        $this->post("/admin/disponibilitate/{$b->id}", ['flavors' => []])->assertForbidden();
        $this->post("/admin/disponibilitate/{$a->id}", ['flavors' => []])->assertRedirect();
        // Resurse fără drept: rapoarte, utilizatori, export cereri.
        $this->get('/admin/rapoarte')->assertForbidden();
        $this->get('/admin/utilizatori')->assertForbidden();
        $this->get('/admin/cereri/export')->assertForbidden();
        $this->get('/admin/n/articole')->assertForbidden();

        // Contabil: citește, dar nu modifică; exportul de cereri îi este refuzat, cel de rapoarte permis.
        $this->actingAs($this->user('contabil'));
        $this->get('/admin/documente')->assertOk();
        $this->post("/admin/documente/{$docB->id}/confirma")->assertForbidden();
        $this->get('/admin/rapoarte?raport=stoc&format=csv')->assertOk();
        $this->get('/admin/cereri/export')->assertForbidden();
        $this->post('/admin/n/articole', ['sku' => 'Y'])->assertForbidden();

        // Marketing nu poate exporta rapoarte nici prin URL direct.
        $this->actingAs($this->user('marketing'));
        $this->get('/admin/rapoarte?raport=stoc&format=csv')->assertForbidden();
    }
}
