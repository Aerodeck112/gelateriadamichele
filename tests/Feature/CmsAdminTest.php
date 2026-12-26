<?php

namespace Tests\Feature;

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Models\Role;
use App\Domain\Content\Models\Gallery;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\PageVersion;
use App\Domain\Content\Models\Redirect;
use App\Domain\Content\Models\SeasonalTheme;
use App\Domain\Content\Models\Setting;
use App\Domain\Content\Services\MediaService;
use App\Domain\Content\Services\PageService;
use App\Domain\Locations\Models\Location;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CmsAdminTest extends TestCase
{
    use RefreshDatabase;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('media');
        $this->tmp = sys_get_temp_dir().'/gdm-cms-'.bin2hex(random_bytes(4));
        mkdir($this->tmp.'/import', 0777, true);
        config(['app.import_dir' => $this->tmp.'/import']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['active' => true]);
        $u->roles()->attach(Role::where('code', $role)->value('id'), ['location_id' => null]);

        return $u;
    }

    /** Rol fără 2FA care poate modifica setările (administratorul cere 2FA, managerul nu are „setari”). */
    private function settingsUser(): User
    {
        $role = Role::create(['code' => 'setari_test', 'name' => 'Setări (test)', 'requires_2fa' => false]);
        foreach (['panou.vede', 'setari.*'] as $p) {
            $role->permissions()->create(['permission' => $p]);
        }

        return $this->user('setari_test');
    }

    private function png(string $name = 'poza.png', int $seed = 1): UploadedFile
    {
        $path = $this->tmp.'/'.$seed.'-'.$name;
        $img = imagecreatetruecolor(40, 30);
        imagefill($img, 0, 0, imagecolorallocate($img, 10 * $seed % 255, 120, 200));
        imagepng($img, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function sections(string $text): array
    {
        return [['type' => 'heading', 'level' => 2, 'text' => 'Titlu de secțiune'], ['type' => 'text', 'text' => $text]];
    }

    private function draft(Page $page, string $text, array $extra = []): PageVersion
    {
        $this->post("/admin/pagini/{$page->id}", ['title' => $page->title, 'sections' => $this->sections($text), 'op' => 'save'] + $extra)
            ->assertRedirect("/admin/pagini/{$page->id}")->assertSessionHasNoErrors();

        return $page->versions()->orderByDesc('version')->first();
    }

    public function test_roles_without_content_rights_are_refused_on_every_cms_action(): void
    {
        $page = Page::create(['path' => '/despre-noi', 'title' => 'Despre noi']);
        $v = app(PageService::class)->saveDraft($page, ['title' => 'Despre noi', 'sections' => []], null, 'import');
        $media = app(MediaService::class)->store($this->png()->getRealPath(), 'poza.png');
        $gallery = Gallery::create(['slug' => 'g', 'title' => 'G']);
        $loc = Location::create(['slug' => 'l1', 'name' => 'L1']);

        $this->get('/admin/pagini')->assertRedirect('/admin/autentificare');

        // Contabilul are doar drepturi de citire: vede, dar nu poate schimba nimic.
        $this->actingAs($this->user('contabil'));
        $this->get('/admin/pagini')->assertOk();
        $this->get("/admin/pagini/{$page->id}")->assertOk()->assertDontSee('Salvează ciorna');
        $this->get('/admin/media')->assertOk();
        $this->get('/admin/setari')->assertOk();
        $this->get('/admin/pagini/noua')->assertForbidden();
        $this->post('/admin/pagini', ['title' => 'X', 'path' => '/x'])->assertForbidden();
        $this->post("/admin/pagini/{$page->id}", ['title' => 'X', 'sections' => $this->sections('x'), 'op' => 'save'])->assertForbidden();
        $this->post("/admin/pagini/{$page->id}/versiuni/{$v->id}/publica")->assertForbidden();
        $this->post("/admin/pagini/{$page->id}/versiuni/{$v->id}/programeaza", ['publish_at' => '2030-01-01T10:00'])->assertForbidden();
        $this->post("/admin/pagini/{$page->id}/versiuni/{$v->id}/restaureaza")->assertForbidden();
        $this->post("/admin/pagini/{$page->id}/retrage")->assertForbidden();
        $this->post('/admin/media', ['files' => [$this->png('alta.png', 2)]])->assertForbidden();
        $this->put("/admin/media/{$media->id}", ['alt' => 'x', 'focal_x' => 0.5, 'focal_y' => 0.5])->assertForbidden();
        $this->delete("/admin/media/{$media->id}")->assertForbidden();
        $this->post('/admin/galerii', ['title' => 'Nouă'])->assertForbidden();
        $this->post("/admin/galerii/{$gallery->id}/fotografii", ['media_ids' => (string) $media->id])->assertForbidden();
        $this->post("/admin/locatii/{$loc->id}/fotografii", ['media_ids' => (string) $media->id])->assertForbidden();
        $this->post('/admin/setari/organizatie', ['name' => 'Altceva', 'city' => 'X'])->assertForbidden();
        $this->get('/admin/import-continut')->assertForbidden();
        $this->post('/admin/import-continut/pachet/ruleaza')->assertForbidden();
        $this->post('/admin/n/redirectionari', ['from_path' => '/a', 'to_path' => '/b', 'code' => 301])->assertForbidden();

        // Laboratorul nu are nici măcar drept de vizualizare a conținutului.
        $this->actingAs($this->user('laborator'));
        foreach (['pagini', "pagini/{$page->id}", 'media', 'media/selector', "media/{$media->id}", 'galerii', "galerii/{$gallery->id}", "locatii/{$loc->id}/fotografii", 'setari', 'import-continut'] as $path) {
            $this->get('/admin/'.$path)->assertForbidden();
        }
        // Managerul are conținut, dar nu setări.
        $this->actingAs($this->user('manager'));
        $this->get('/admin/setari')->assertForbidden();

        $this->assertSame(1, PageVersion::count());
        $this->assertSame(1, Media::count());
        $this->assertNull(Setting::find('organizatie'));
        $this->assertFalse($page->fresh()->locally_edited);
    }

    public function test_draft_preview_publish_and_later_drafts_stay_hidden(): void
    {
        $this->actingAs($this->user('marketing'));
        $this->post('/admin/pagini', ['title' => 'Povestea noastră', 'path' => '/povestea-noastra'])->assertSessionHasNoErrors();
        $page = Page::where('path', '/povestea-noastra')->firstOrFail();
        $this->post('/admin/pagini', ['title' => 'Dublură', 'path' => '/povestea-noastra'])->assertSessionHasErrors('path');
        $this->post('/admin/pagini', ['title' => 'Rezervat', 'path' => '/admin/ceva'])->assertSessionHasErrors('path');

        // Operațiile pe secțiuni (adaugă / mută) nu salvează nimic.
        $this->post("/admin/pagini/{$page->id}", ['title' => 'Povestea noastră', 'sections' => $this->sections('Nesalvat'), 'op' => 'up:1'])->assertRedirect();
        $this->assertSame(1, $page->versions()->count());
        $this->get("/admin/pagini/{$page->id}")->assertOk()->assertSeeInOrder(['Nesalvat', 'Titlu de secțiune']);

        // Secțiune invalidă: buton cu legătură javascript:.
        $this->post("/admin/pagini/{$page->id}", ['title' => 'P', 'op' => 'save', 'sections' => [['type' => 'button', 'text' => 'Apasă', 'href' => 'javascript:alert(1)']]])->assertSessionHasErrors('s0');
        $this->assertSame(1, $page->versions()->count());

        $v2 = $this->draft($page, 'Text publicat în aprilie.', ['seo_title' => 'Titlu SEO', 'seo_description' => 'Descriere pentru căutare.']);
        $this->assertSame('ciorna', $v2->status);
        $this->assertTrue($page->fresh()->locally_edited);
        $this->get('/povestea-noastra')->assertNotFound();

        // Previzualizare: doar cu legătură semnată.
        $signed = $this->get("/admin/pagini/{$page->id}/versiuni/{$v2->id}/previzualizare")->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('signature=', $signed);
        $this->get($signed)->assertOk()->assertSee('Text publicat în aprilie.')->assertHeader('X-Robots-Tag', 'noindex');
        $this->get("/previzualizare/{$v2->id}")->assertForbidden();
        $this->get('/povestea-noastra')->assertNotFound();

        $this->post("/admin/pagini/{$page->id}/versiuni/{$v2->id}/publica")->assertSessionHasNoErrors();
        $this->get('/povestea-noastra')->assertOk()->assertSee('Text publicat în aprilie.')->assertSee('Titlu SEO')->assertSee('Descriere pentru căutare.');

        // O ciornă nouă nu schimbă site-ul public.
        $v3 = $this->draft($page, 'Ciornă nepublicată încă.');
        $this->get('/povestea-noastra')->assertOk()->assertSee('Text publicat în aprilie.')->assertDontSee('Ciornă nepublicată încă.');
        $this->assertSame($v2->id, $page->fresh()->published_version_id);
        $this->assertSame('ciorna', $v3->status);

        // Retragere: pagina dispare de pe site, versiunile rămân.
        $this->post("/admin/pagini/{$page->id}/retrage")->assertSessionHasNoErrors();
        $this->get('/povestea-noastra')->assertNotFound();
        $this->assertSame(3, $page->versions()->count());

        foreach (['pagini.creat', 'pagini.ciorna', 'pagini.publicat', 'pagini.retras'] as $action) {
            $this->assertTrue(AuditLog::where('action', $action)->where('subject_id', $page->id)->exists(), $action);
        }
    }

    public function test_old_version_is_restored_as_new_draft_without_touching_history_or_public_page(): void
    {
        $this->actingAs($this->user('marketing'));
        $page = Page::create(['path' => '/cum-producem', 'title' => 'Cum producem']);
        $v1 = $this->draft($page, 'Prima variantă.');
        $v2 = $this->draft($page, 'A doua variantă.');
        $this->post("/admin/pagini/{$page->id}/versiuni/{$v2->id}/publica");

        $this->post("/admin/pagini/{$page->id}/versiuni/{$v1->id}/restaureaza")->assertSessionHasNoErrors();
        $v3 = $page->versions()->orderByDesc('version')->first();
        $this->assertSame(3, $v3->version);
        $this->assertSame('ciorna', $v3->status);
        $this->assertEquals($v1->content, $v3->content);
        $this->assertEquals('Prima variantă.', $v1->fresh()->content['sections'][1]['text']);
        $this->get('/cum-producem')->assertSee('A doua variantă.')->assertDontSee('Prima variantă.');
        $this->get("/admin/pagini/{$page->id}")->assertOk()->assertSee('Prima variantă.');

        // O versiune a altei pagini nu poate fi folosită prin adresa acestei pagini.
        $other = Page::create(['path' => '/alta', 'title' => 'Alta']);
        $this->post("/admin/pagini/{$other->id}/versiuni/{$v1->id}/restaureaza")->assertNotFound();
        $this->post("/admin/pagini/{$other->id}/versiuni/{$v1->id}/publica")->assertNotFound();
    }

    public function test_scheduled_version_goes_public_only_when_due(): void
    {
        $this->actingAs($this->user('marketing'));
        $page = Page::create(['path' => '/program-de-vara', 'title' => 'Program de vară']);
        $v1 = $this->draft($page, 'Conținut vechi.');
        $this->post("/admin/pagini/{$page->id}/versiuni/{$v1->id}/publica");
        $v2 = $this->draft($page, 'Conținut programat.');

        $this->post("/admin/pagini/{$page->id}/versiuni/{$v2->id}/programeaza", ['publish_at' => now('Europe/Bucharest')->subHour()->format('Y-m-d\TH:i')])->assertSessionHasErrors('publish_at');
        $this->post("/admin/pagini/{$page->id}/versiuni/{$v2->id}/programeaza", ['publish_at' => now('Europe/Bucharest')->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame('programat', $v2->fresh()->status);

        $this->assertSame(0, app(PageService::class)->publishDue());
        $this->get('/program-de-vara')->assertSee('Conținut vechi.')->assertDontSee('Conținut programat.');

        $this->travelTo(now()->addDays(2)->addMinutes(5));
        $this->assertSame(1, app(PageService::class)->publishDue());
        $this->get('/program-de-vara')->assertSee('Conținut programat.')->assertDontSee('Conținut vechi.');
        $this->assertSame('publicat', $v2->fresh()->status);
        $this->assertSame('arhivat', $v1->fresh()->status);
        $this->assertSame(0, app(PageService::class)->publishDue());
    }

    public function test_media_upload_checks_real_content_and_delete_is_refused_while_used(): void
    {
        $this->actingAs($this->user('marketing'));
        $php = $this->tmp.'/shell.jpg';
        file_put_contents($php, "<?php system(\$_GET['c']); ?>");
        $this->post('/admin/media', ['files' => [new UploadedFile($php, 'vacanta.jpg', 'image/jpeg', null, true)]])->assertSessionHasErrors('f0');
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('media')->allFiles());

        // Un fișier bun și unul rău în aceeași încărcare: cel bun intră, cel rău este raportat.
        $this->post('/admin/media', ['files' => [$this->png(), new UploadedFile($php, 'alta.png', 'image/png', null, true)]])->assertSessionHasErrors('f1');
        $m = Media::sole();
        $this->assertSame('image/png', $m->mime);
        $this->assertTrue($m->needs_review);
        Storage::disk('media')->assertExists($m->path);
        foreach (Storage::disk('media')->allFiles() as $f) {
            $this->assertDoesNotMatchRegularExpression('/\.(php|phtml|jpg)$/', $f);
        }

        $this->put("/admin/media/{$m->id}", ['alt' => 'Cupă de fistic', 'focal_x' => 1.4, 'focal_y' => 0.5])->assertSessionHasErrors('focal_x');
        $this->put("/admin/media/{$m->id}", ['alt' => 'Cupă de fistic', 'caption' => 'Legendă', 'credit' => 'Ana', 'focal_x' => 0.25, 'focal_y' => 0.8])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame(['Cupă de fistic', 'Ana', 0.25, 0.8, false], [$m->alt, $m->credit, (float) $m->focal_x, (float) $m->focal_y, $m->needs_review]);

        // Folosit într-o galerie și într-o ciornă de pagină: nu se poate șterge.
        $this->post('/admin/galerii', ['title' => 'Vara 2027'])->assertSessionHasNoErrors();
        $g = Gallery::sole();
        $this->post("/admin/galerii/{$g->id}/fotografii", ['media_ids' => "{$m->id}, 99999"])->assertSessionHasNoErrors();
        $this->assertSame(1, $g->items()->count());
        $page = Page::create(['path' => '/foto', 'title' => 'Foto']);
        $this->post("/admin/pagini/{$page->id}", ['title' => 'Foto', 'op' => 'save', 'sections' => [['type' => 'image', 'media_id' => $m->id, 'alt' => '']]])->assertSessionHasNoErrors();
        $this->post("/admin/pagini/{$page->id}", ['title' => 'Foto', 'op' => 'save', 'sections' => [['type' => 'image', 'media_id' => 99999]]])->assertSessionHasErrors('s0');
        $this->get("/admin/media/{$m->id}")->assertOk()->assertSee('Vara 2027')->assertSee('/foto');
        $this->delete("/admin/media/{$m->id}")->assertSessionHasErrors('_');
        $this->assertSame(1, Media::count());

        $this->delete("/admin/galerii/{$g->id}/fotografii/".$g->items()->value('id'))->assertSessionHasNoErrors();
        $this->delete("/admin/media/{$m->id}")->assertSessionHasErrors('_'); // încă în ciorna paginii
        $this->post("/admin/pagini/{$page->id}", ['title' => 'Foto', 'op' => 'save', 'sections' => $this->sections('Fără imagine.')]);
        $this->delete("/admin/media/{$m->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->assertTrue(AuditLog::where('action', 'media.sters')->exists());
    }

    public function test_gallery_and_location_photos_keep_their_order(): void
    {
        $this->actingAs($this->user('manager'));
        $ids = [];
        foreach ([1, 2, 3] as $n) {
            $ids[] = app(MediaService::class)->store($this->png("p$n.png", $n)->getRealPath(), "p$n.png")->id;
        }
        $g = Gallery::create(['slug' => 'vara', 'title' => 'Vara']);
        $this->post("/admin/galerii/{$g->id}/fotografii", ['media_ids' => implode(',', $ids)])->assertSessionHasNoErrors();
        $order = fn () => $g->items()->orderBy('sort')->pluck('media_id')->all();
        $this->assertSame($ids, $order());
        $last = $g->items()->where('media_id', $ids[2])->value('id');
        $this->put("/admin/galerii/{$g->id}/fotografii/{$last}", ['op' => 'up'])->assertSessionHasNoErrors();
        $this->assertSame([$ids[0], $ids[2], $ids[1]], $order());
        $this->put("/admin/galerii/{$g->id}/fotografii/{$last}", ['caption' => 'Terasa'])->assertSessionHasNoErrors();
        $this->assertSame('Terasa', $g->items()->find($last)->caption);
        $this->get("/admin/galerii/{$g->id}")->assertOk()->assertSee('Terasa');

        $loc = Location::create(['slug' => 'l1', 'name' => 'L1']);
        $this->post("/admin/locatii/{$loc->id}/fotografii", ['media_ids' => "{$ids[0]} {$ids[1]}"])->assertSessionHasNoErrors();
        $row = DB::table('location_media')->where('media_id', $ids[1])->value('id');
        $this->post("/admin/locatii/{$loc->id}/fotografii/{$row}", ['op' => 'up'])->assertSessionHasNoErrors();
        $this->assertSame([$ids[1], $ids[0]], $loc->media()->pluck('media.id')->all());
        $this->post("/admin/locatii/{$loc->id}/fotografii/{$row}", ['op' => 'remove'])->assertSessionHasNoErrors();
        $this->assertSame([$ids[0]], $loc->media()->pluck('media.id')->all());
        $this->get("/admin/locatii/{$loc->id}/fotografii")->assertOk();
        $this->assertSame(3, Media::count()); // scoaterea din liste nu șterge fișiere
    }

    public function test_settings_are_validated_and_change_the_public_site(): void
    {
        $this->actingAs($this->settingsUser());
        $this->get('/admin/setari')->assertOk()->assertSee('Salvează organizația');
        // Înainte de salvare site-ul folosește valorile implicite. (Nu cerem aici pagina publică: în teste controllerul site-ului
        // este refolosit între cereri și și-ar păstra setările citite prima dată.)
        $this->assertNull(app(\App\Domain\Content\Services\Site::class)->get('organizatie')['hours_text']);

        $this->post('/admin/setari/organizatie', ['name' => 'Gelateria da Michele', 'legal_name' => 'Firma de Test SRL', 'city' => 'Târgu Mureș',
            'hours_text' => 'Zilnic 10–22 (text de test)', 'instagram' => 'https://instagram.example.test/gdm', 'logo_media_id' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/admin/setari/meniu', ['rows' => [
            ['pos' => 20, 'label' => 'Contact', 'href' => '/contact'], ['pos' => 10, 'label' => 'Gusturi de test', 'href' => '/arome'], ['pos' => '', 'label' => '', 'href' => ''],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([['Gusturi de test', '/arome'], ['Contact', '/contact']], Setting::find('meniu')->value);
        $home = $this->get('/')->assertOk();
        $home->assertSee('Zilnic 10–22 (text de test)');
        $home->assertSee('Firma de Test SRL');
        $home->assertSee('https://instagram.example.test/gdm');
        $home->assertSeeInOrder(['Gusturi de test', 'Contact']);

        // Tipuri greșite: nimic nu se salvează.
        $this->post('/admin/setari/organizatie', ['name' => '', 'city' => 'X', 'facebook' => 'javascript:alert(1)', 'logo_media_id' => 4242])->assertSessionHasErrors(['name', 'facebook', 'logo_media_id']);
        $this->assertSame('Firma de Test SRL', Setting::find('organizatie')->value['legal_name']);
        $this->post('/admin/setari/scena', ['enabled' => 1, 'cone_color' => 'maro', 'cone_height' => 9, 'cone_width' => 1, 'waffle_density' => 1, 'scoop_size' => 1, 'scoops' => 12])
            ->assertSessionHasErrors(['cone_color', 'cone_height', 'scoops']);
        $this->assertNull(Setting::find('scena'));
        $this->post('/admin/setari/scena', ['enabled' => 0, 'cone_color' => '#AA8855', 'cone_height' => '1,2', 'cone_width' => 1, 'waffle_density' => 1, 'scoop_size' => 0.9, 'scoops' => 2,
            'waffle_pattern' => 'patrat', 'sleeve' => 1, 'sleeve_height' => '0,5', 'sleeve_color' => '#FFFFFF', 'sleeve_band_color' => '#101010'])->assertSessionHasNoErrors();
        $this->assertEquals(['enabled' => false, 'cone_color' => '#aa8855', 'cone_height' => 1.2, 'cone_width' => 1.0, 'waffle_density' => 1.0, 'scoop_size' => 0.9, 'scoops' => 2,
            'waffle_pattern' => 'patrat', 'sleeve' => true, 'sleeve_height' => 0.5, 'sleeve_color' => '#ffffff', 'sleeve_band_color' => '#101010'], Setting::find('scena')->value);
        $this->post('/admin/setari/analytics', ['ga4_id' => '<script>'])->assertSessionHasErrors('ga4_id');
        $this->post('/admin/setari/crm', ['retention_months' => 0])->assertSessionHasErrors('retention_months');
        $this->post('/admin/setari/altceva', [])->assertNotFound();
        $this->assertTrue(AuditLog::where('action', 'setari.organizatie')->exists());
        $this->get('/admin/setari')->assertOk()->assertSee('Firma de Test SRL');
    }

    public function test_redirect_to_itself_and_redirect_loops_are_refused(): void
    {
        $this->actingAs($this->user('manager'));
        $add = fn (string $from, string $to) => $this->post('/admin/n/redirectionari', ['from_path' => $from, 'to_path' => $to, 'code' => 301]);
        $add('/vechi', '/nou')->assertSessionHasNoErrors();
        $add('/nou', '/mai-nou')->assertSessionHasNoErrors();
        $add('/x', '/x')->assertSessionHasErrors('_');
        $add('/x/', '/x')->assertSessionHasErrors('_');
        $add('/nou', '/vechi')->assertSessionHasErrors('_');       // buclă directă
        $add('/mai-nou', '/vechi')->assertSessionHasErrors('_');   // buclă prin lanț: vechi → nou → mai-nou → vechi
        $add('/y', 'fara-slash')->assertSessionHasErrors('_');
        $this->assertSame(2, Redirect::count());
        $add('/extern', 'https://example.test/pagina')->assertSessionHasNoErrors();

        // Editarea unei redirecționări existente este verificată la fel.
        $first = Redirect::where('from_path', '/vechi')->first();
        $this->put("/admin/n/redirectionari/{$first->id}", ['from_path' => '/vechi', 'to_path' => '/vechi', 'code' => 301])->assertSessionHasErrors('_');
        $this->put("/admin/n/redirectionari/{$first->id}", ['from_path' => '/vechi', 'to_path' => '/altundeva', 'code' => 302])->assertSessionHasNoErrors();
        $this->get('/vechi')->assertRedirect('/altundeva')->assertStatus(302);
    }

    public function test_seasonal_theme_preview_needs_a_signed_link(): void
    {
        $this->actingAs($this->user('marketing'));
        $theme = SeasonalTheme::create(['code' => 'iarna', 'name' => 'Iarnă', 'starts_on' => '2020-01-01', 'ends_on' => '2020-01-31', 'approved' => false,
            'settings' => ['accent' => '#113355', 'message' => 'Mesaj de iarnă (test)']]);
        $this->get('/')->assertDontSee('Mesaj de iarnă (test)');
        $signed = $this->get("/admin/teme/{$theme->id}/previzualizare")->assertRedirect()->headers->get('Location');
        $this->get($signed)->assertOk()->assertSee('Mesaj de iarnă (test)')->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/previzualizare-tema/iarna')->assertForbidden();
    }

    /** Pachet minim în formatul tools/capture (schemaVersion 1): două pagini și o imagine. */
    private function package(string $name): string
    {
        $dir = $this->tmp.'/import/'.$name;
        mkdir($dir.'/media', 0777, true);
        $src = $this->png('import.png', 7)->getRealPath();
        $sha = hash_file('sha256', $src);
        copy($src, "$dir/media/$sha.png");
        $page = fn (string $id, string $path, string $text) => ['id' => $id, 'sourceUrl' => 'https://vechi.example.test'.$path, 'path' => $path, 'title' => "Titlu $id", 'metaDescription' => null, 'blocks' => [
            ['id' => "$id-b0", 'order' => 0, 'type' => 'heading', 'level' => 1, 'text' => "Pagina $id", 'region' => 'main', 'hidden' => false],
            ['id' => "$id-b1", 'order' => 1, 'type' => 'paragraph', 'text' => $text, 'region' => 'main', 'hidden' => false],
            ['id' => "$id-b2", 'order' => 2, 'type' => 'image', 'mediaId' => $sha, 'alt' => 'Imagine importată', 'region' => 'main', 'hidden' => false],
        ]];
        file_put_contents("$dir/content.json", json_encode(['schemaVersion' => 1, 'generatedAt' => '2027-01-10T09:00:00.000Z', 'source' => ['starts' => ['https://vechi.example.test/'], 'platform' => 'WordPress'],
            'pages' => [$page('p1', '/despre-noi/', 'Text importat unu.'), $page('p2', '/cum-producem/', 'Text importat doi.')],
            'media' => [['id' => $sha, 'file' => "media/$sha.png", 'mime' => 'image/png', 'sha256' => $sha, 'originalUrls' => ['https://vechi.example.test/wp-content/uploads/import.png'], 'alt' => 'Imagine importată']],
        ]));
        file_put_contents("$dir/checksums.json", json_encode(['algorithm' => 'sha256', 'files' => ['content.json' => hash_file('sha256', "$dir/content.json"), "media/$sha.png" => $sha]]));

        return $dir;
    }

    public function test_import_simulation_writes_nothing_and_real_import_is_resumable_and_respects_local_edits(): void
    {
        $this->actingAs($this->user('marketing'));
        $dir = $this->package('pachet-test');
        // O pagină deja editată în panou: importul nu are voie să o atingă.
        $local = Page::create(['path' => '/cum-producem', 'title' => 'Cum producem']);
        $this->draft($local, 'Text scris în panou.');
        $before = ['pages' => Page::count(), 'versions' => PageVersion::count(), 'media' => Media::count(), 'redirects' => Redirect::count()];

        $this->get('/admin/import-continut?pachet=pachet-test')->assertOk()->assertSee('toate sumele de control corespund');
        $this->post('/admin/import-continut/pachet-test/simulare')->assertSessionHasNoErrors()->assertSessionHas('simulation', function ($s) {
            return $s['report']['pagini']['create'] === 1 && $s['report']['pagini']['actualizate'] === 0 && $s['report']['pagini']['protejate_editare_locala'] === ['/cum-producem']
                && $s['report']['media']['importat'] === 1 && $s['report']['media']['existent'] === 0;
        });
        $this->assertSame($before, ['pages' => Page::count(), 'versions' => PageVersion::count(), 'media' => Media::count(), 'redirects' => Redirect::count()]);
        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->assertFileDoesNotExist("$dir/import-state.json");
        $this->assertFileDoesNotExist("$dir/import-state-simulare.json");

        // Nume de pachet în afara directorului de import.
        symlink($this->tmp, $this->tmp.'/import/legatura');
        $this->post('/admin/import-continut/legatura/simulare')->assertNotFound();
        $this->post('/admin/import-continut/..pachet/simulare')->assertNotFound();
        $this->post('/admin/import-continut/inexistent/ruleaza')->assertNotFound();

        // Import real, lot cu lot (cereri JSON, ca din interfață), până la final.
        $calls = 0;
        do {
            $r = $this->postJson('/admin/import-continut/pachet-test/ruleaza')->assertOk()->json();
        } while (! $r['done'] && ++$calls < 10);
        $this->assertTrue($r['done']);
        $this->assertSame(1, Media::count());
        $imported = Page::where('path', '/despre-noi')->firstOrFail();
        $this->assertNull($imported->published_version_id);
        $this->assertFalse($imported->locally_edited);
        $this->assertSame('import', $imported->versions()->sole()->origin);
        $this->get('/despre-noi')->assertNotFound(); // importul creează doar ciorne
        // Pagina editată local a rămas cu singura ei versiune, cea din panou.
        $this->assertSame(1, $local->versions()->count());
        $this->assertSame('Text scris în panou.', $local->versions()->sole()->content['sections'][1]['text']);

        $this->get('/admin/import-continut?pachet=pachet-test')->assertOk()->assertSee('Raport de reconciliere')->assertSee('editată local — neatinsă de import');
        // Editorul deschide ciorna importată, cu imaginea legată prin SHA-256.
        $this->get("/admin/pagini/{$imported->id}")->assertOk()->assertSee('Text importat unu.')->assertSee('Imagine venită din import');

        // Reluarea după final nu dublează nimic.
        $this->postJson('/admin/import-continut/pachet-test/ruleaza')->assertOk()->assertJson(['done' => true]);
        $this->assertSame(1, $imported->versions()->count());
        $this->assertSame(1, Media::count());

        // Pachet modificat după generare: importul este refuzat la verificarea de integritate.
        $bad = $this->package('pachet-stricat');
        file_put_contents(glob("$bad/media/*.png")[0], 'alt conținut');
        $this->post('/admin/import-continut/pachet-stricat/simulare')->assertSessionHas('simulation', fn ($s) => $s['report'] === null && count($s['summary']['integrity_errors']) === 1);
        $this->postJson('/admin/import-continut/pachet-stricat/ruleaza')->assertStatus(422);
        $this->assertSame(1, Media::count());
    }

    public function test_every_cms_screen_renders_for_a_manager(): void
    {
        $this->actingAs($this->user('manager'));
        $m = app(MediaService::class)->store($this->png()->getRealPath(), 'poza.png', ['alt' => 'Poză']);
        $page = Page::create(['path' => '/toate', 'title' => 'Toate secțiunile']);
        $this->post("/admin/pagini/{$page->id}", ['title' => 'Toate secțiunile', 'op' => 'save', 'sections' => [
            ['type' => 'heading', 'level' => 3, 'text' => 'Subtitlu'], ['type' => 'text', 'text' => "Un paragraf.\n\nAl doilea."],
            ['type' => 'list', 'items' => "unu\ndoi\n\n", 'ordered' => 1], ['type' => 'button', 'text' => 'Contact', 'href' => '/contact'],
            ['type' => 'image', 'media_id' => $m->id, 'caption' => 'Legenda imaginii'],
            ['type' => 'faq', 'items' => [['q' => 'Aveți fără lactoză?', 'a' => 'Întrebați la tejghea.'], ['q' => '', 'a' => '']]],
            ['type' => 'steps', 'items' => [['title' => 'Pasul întâi', 'text' => 'Descriere', 'media_id' => $m->id], ['title' => '', 'text' => '']]],
        ]])->assertSessionHasNoErrors();
        $v = $page->versions()->sole();
        $this->assertSame(['unu', 'doi'], $v->content['sections'][2]['items']);
        $this->assertCount(1, $v->content['sections'][5]['items']);
        $this->assertSame($m->id, $v->content['sections'][6]['items'][0]['media_id']);
        $this->post("/admin/pagini/{$page->id}/versiuni/{$v->id}/publica");
        $this->get('/toate')->assertOk()->assertSee('Subtitlu')->assertSee('Al doilea.')->assertSee('Legenda imaginii')->assertSee('Aveți fără lactoză?')->assertSee('Pasul întâi');

        $g = Gallery::create(['slug' => 'g', 'title' => 'G']);
        $loc = Location::create(['slug' => 'l1', 'name' => 'L1']);
        $this->package('pachet-ecran');
        foreach (['pagini', 'pagini/noua', "pagini/{$page->id}", "pagini/{$page->id}?versiune={$v->id}", 'media', 'media?tip=fara-alt&q=po', 'media/selector?tip=imagini', "media/{$m->id}",
            'galerii', "galerii/{$g->id}", "locatii/{$loc->id}/fotografii", 'import-continut', 'import-continut?pachet=pachet-ecran', 'n/teme', 'n/redirectionari', 'n/locatii'] as $path) {
            $this->get('/admin/'.$path)->assertOk();
        }
        $this->get("/admin/pagini/{$page->id}?versiune=999999")->assertNotFound();
    }
}
