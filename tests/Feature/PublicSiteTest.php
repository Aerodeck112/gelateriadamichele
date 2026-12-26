<?php

namespace Tests\Feature;

use App\Domain\Content\Models\Flavor;
use App\Domain\Content\Models\Redirect;
use App\Domain\Content\Services\AvailabilityService;
use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Models\Inquiry;
use App\Domain\Crm\Services\InquiryService;
use App\Domain\Locations\Models\Location;
use App\Domain\Locations\Services\OpeningHours;
use App\Mail\InquiryReceived;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    private function location(array $extra = []): Location
    {
        $l = Location::create($extra + ['slug' => 'piata-teatrului', 'name' => 'Piața Teatrului', 'address' => 'Piața Teatrului nr. 10', 'public_status' => 'publicat',
            'commercial_status' => 'activ', 'schedule_confirmed' => true, 'maps_url' => 'https://maps.example.test/traseu']);
        foreach (range(1, 7) as $d) {
            $l->hours()->create(['weekday' => $d, 'opens' => '09:00', 'closes' => '22:00']);
        }

        return $l->load('hours', 'exceptions');
    }

    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'Europe/Bucharest');
    }

    public function test_open_now_respects_schedule_special_closure_and_unconfirmed_schedule(): void
    {
        $h = new OpeningHours;
        $l = $this->location();
        $this->assertSame('deschis', $h->status($l, $this->at('2027-07-14 12:00'))['state']);
        $this->assertSame('inchis', $h->status($l, $this->at('2027-07-14 23:10'))['state']);
        $this->assertSame('Deschide la 09:00', $h->status($l, $this->at('2027-07-14 07:00'))['label']);

        // Închidere specială: are prioritate față de programul săptămânal.
        $l->exceptions()->create(['date' => '2027-07-15', 'closed' => true, 'note' => 'Închis pentru eveniment privat']);
        $l->load('exceptions');
        $closed = $h->status($l, $this->at('2027-07-15 12:00'));
        $this->assertSame(['inchis', 'Închis pentru eveniment privat'], [$closed['state'], $closed['label']]);
        $this->assertSame('deschis', $h->status($l, $this->at('2027-07-16 12:00'))['state']);
        // Program special scurtat.
        $l->exceptions()->create(['date' => '2027-07-17', 'closed' => false, 'opens' => '10:00', 'closes' => '14:00']);
        $l->load('exceptions');
        $this->assertSame('inchis', $h->status($l, $this->at('2027-07-17 15:00'))['state']);
        $this->assertSame('deschis', $h->status($l, $this->at('2027-07-17 11:00'))['state']);

        // Fără program confirmat nu se afirmă nimic.
        $l->update(['schedule_confirmed' => false]);
        $this->assertSame('Verifică programul', $h->status($l, $this->at('2027-07-14 12:00'))['label']);
        // Sezon.
        $l->update(['schedule_confirmed' => true, 'season_start' => '2027-05-01', 'season_end' => '2027-09-30']);
        $this->assertSame('Închis în afara sezonului', $h->status($l, $this->at('2027-12-14 12:00'))['label']);
    }

    public function test_daily_availability_expires_and_falls_back_to_catalog_without_promises(): void
    {
        $l = $this->location();
        $a = Flavor::create(['slug' => 'fistic', 'name' => 'Fistic', 'status' => 'publicat']);
        $b = Flavor::create(['slug' => 'afine', 'name' => 'Afine', 'status' => 'publicat']);
        Flavor::create(['slug' => 'ciorna', 'name' => 'Nepublicată', 'status' => 'ciorna']);
        $svc = new AvailabilityService;
        $svc->publish($l, [$a->id], null, $this->at('2027-07-14 10:00'));

        $same = $svc->forLocation($l, $this->at('2027-07-14 21:00'));
        $this->assertTrue($same['fresh']);
        $this->assertSame(['Fistic'], $same['flavors']->pluck('name')->all());

        $next = $svc->forLocation($l, $this->at('2027-07-15 00:05'));
        $this->assertFalse($next['fresh']);
        $this->assertNull($next['updated_at']);
        $this->assertSame(['Fistic', 'Afine'], $next['flavors']->pluck('name')->all());
    }

    public function test_public_pages_render_with_seo_basics_and_only_validated_structured_data(): void
    {
        $l = $this->location(['latitude' => 46.5, 'longitude' => 24.5, 'coordinates_verified' => false]);
        Location::create(['slug' => 'zoo', 'name' => 'Zoo', 'public_status' => 'publicat', 'commercial_status' => 'neverificat']);
        Location::create(['slug' => 'ascuns', 'name' => 'Ascuns', 'public_status' => 'ciorna']);
        Flavor::create(['slug' => 'fistic', 'name' => 'Fistic', 'status' => 'publicat', 'allergens' => ['lapte'], 'allergens_verified' => false]);

        $home = $this->get('/')->assertOk()->assertSee('<html lang="ro"', false)->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertSee('Înghețată artizanală în Târgu Mureș')->assertSee('https://maps.example.test/traseu')->assertDontSee('Ascuns');
        $html = $home->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, '"@type":"IceCreamShop"')); // doar punctul validat
        $this->assertStringNotContainsString('GeoCoordinates', $html);        // coordonate nevalidate → omise
        $this->assertStringNotContainsString('aggregateRating', $html);
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        foreach ($m[1] as $json) {
            $this->assertIsArray(json_decode($json, true));
        }

        $this->get('/locatii/piata-teatrului')->assertOk()->assertSee('Piața Teatrului nr. 10')->assertSee('09:00 – 22:00');
        $this->get('/locatii/zoo')->assertOk()->assertSee('Verifică programul');
        $this->get('/locatii/ascuns')->assertNotFound();
        $this->get('/arome')->assertOk()->assertSee('Fistic')->assertDontSee('lapte'); // alergeni neverificați: nu se publică
        $this->get('/sitemap.xml')->assertOk()->assertSee(url('/locatii/piata-teatrului'))->assertDontSee('ascuns');
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('/sitemap.xml'));
        $this->get('/nu-exista')->assertNotFound()->assertSee('Pagina nu a fost găsită');

        // Rutele vechi cu „/” final și redirecționările duc direct la echivalent, nu la pagina principală.
        // Clientul de test elimină „/” final, deci cererea se construiește direct.
        $slash = app(\Illuminate\Contracts\Http\Kernel::class)->handle(\Illuminate\Http\Request::create('/locatii/piata-teatrului/?sursa=vechi'));
        $this->assertSame([301, '/locatii/piata-teatrului?sursa=vechi'], [$slash->getStatusCode(), parse_url($slash->headers->get('Location'), PHP_URL_PATH).'?'.parse_url($slash->headers->get('Location'), PHP_URL_QUERY)]);
        Redirect::create(['from_path' => '/despre/', 'to_path' => '/despre-noi', 'code' => 301]);
        $this->get('/despre/')->assertStatus(301)->assertRedirect('/despre-noi');
        $this->assertSame(1, Redirect::first()->hits);
    }

    private function payload(string $key): array
    {
        return ['idempotency_key' => $key, 'stamp' => Crypt::encryptString((string) (time() - 30)), 'name' => 'Persoană Test', 'email' => 'test@example.test',
            'event_type' => 'nuntă', 'event_date' => now()->addMonth()->toDateString(), 'event_city' => 'Târgu Mureș', 'guests' => 120, 'privacy' => '1'];
    }

    public function test_event_request_twice_with_same_key_creates_one_record_and_survives_smtp_failure(): void
    {
        // SMTP indisponibil: cererea se salvează oricum, vizitatorul primește confirmarea.
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection refused'));
        $key = (string) Str::uuid();
        $first = $this->post('/evenimente', $this->payload($key))->assertRedirect();
        $reference = session('inquiry_reference');
        $this->assertMatchesRegularExpression('/^GDM-\d{2}-\d{5}$/', $reference);
        $this->post('/evenimente', $this->payload($key))->assertRedirect();
        $this->assertSame($reference, session('inquiry_reference'));

        $this->assertSame(1, Inquiry::count());
        $this->assertSame(1, Customer::count());
        $inquiry = Inquiry::first();
        $this->assertSame(['esuat', 1, false], [$inquiry->notification_status, $inquiry->notification_attempts, $inquiry->marketing_consent]);
        $this->assertNotNull($inquiry->notification_next_at);
        $this->followingRedirects()->get('/evenimente')->assertOk();

        // SMTP revine: cron-ul retrimite o singură dată.
        app()->forgetInstance('mail.manager');
        Mail::clearResolvedInstances();
        Mail::fake();
        $this->travel(10)->minutes();
        $svc = app(InquiryService::class);
        $this->assertSame(1, $svc->retryPending());
        $this->assertSame(0, $svc->retryPending());
        Mail::assertSent(InquiryReceived::class, 1);
        $this->assertSame('trimis', $inquiry->fresh()->notification_status);
    }

    public function test_form_validation_spam_trap_and_offer_pdf(): void
    {
        Mail::fake();
        $this->post('/evenimente', ['idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors(['name', 'email', 'event_date', 'guests', 'privacy']);
        // Capcană anti-spam: răspuns identic, fără salvare.
        $this->post('/contact', ['website' => 'http://spam', 'message' => 'x'] + $this->payload((string) Str::uuid()))->assertRedirect();
        $this->post('/contact', ['stamp' => Crypt::encryptString((string) time()), 'message' => 'x'] + $this->payload((string) Str::uuid()))->assertRedirect();
        $this->assertSame(0, Inquiry::count());

        $this->post('/evenimente', $this->payload((string) Str::uuid()));
        $inquiry = Inquiry::firstOrFail();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $manager = \App\Models\User::factory()->create(['active' => true]);
        $manager->roles()->attach(\App\Domain\Access\Models\Role::where('code', 'manager')->value('id'));
        $this->actingAs($manager)->post("/admin/cereri/{$inquiry->id}/oferta", ['lines' => [['descriere' => 'Gelato pentru 120 de invitați', 'cantitate' => '120', 'pret_unitar' => '12.50']]])->assertRedirect();
        $offer = $inquiry->offers()->firstOrFail();
        $this->assertSame('1500.00', $offer->total);
        $this->assertSame('ofertat', $inquiry->fresh()->status);
        $pdf = $this->get("/admin/oferte/{$offer->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Anonimizare autorizată.
        $this->post("/admin/cereri/{$inquiry->id}/anonimizare")->assertRedirect();
        $this->assertSame(['Anonimizat', null], [$inquiry->fresh()->name, $inquiry->fresh()->phone]);
    }
}
