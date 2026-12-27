<?php

namespace Database\Seeders;

use App\Domain\Access\Models\Role;
use App\Domain\Content\Models\Flavor;
use App\Domain\Content\Models\Gallery;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\AvailabilityService;
use App\Domain\Content\Services\MediaService;
use App\Domain\Content\Services\PageService;
use App\Domain\Locations\Models\Location;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * DATE SINTETICE, doar pentru dezvoltare și QA. Nu se rulează la instalare și nu intră în pachetul de producție.
 * Toate textele și imaginile sunt marcate „PROBĂ”.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_if(app()->environment('production'), 500, 'DemoSeeder nu rulează în producție.');
        $this->call(BaselineSeeder::class);
        $media = app(MediaService::class);
        $img = function (string $label, string $hex, int $w = 1600, int $h = 1200) use ($media) {
            $im = imagecreatetruecolor($w, $h);
            [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
            for ($y = 0; $y < $h; $y++) {
                $k = $y / $h;
                imageline($im, 0, $y, $w, $y, imagecolorallocate($im, (int) ($r * (1 - .35 * $k)), (int) ($g * (1 - .35 * $k)), (int) ($b * (1 - .35 * $k))));
            }
            $white = imagecolorallocate($im, 255, 255, 255);
            for ($i = 0; $i < 6; $i++) {
                imagestring($im, 5, 40, 40 + $i * 0, 'IMAGINE DE PROBA - '.$label, $white);
            }
            imagefilledellipse($im, (int) ($w * .5), (int) ($h * .55), (int) ($w * .4), (int) ($h * .5), imagecolorallocatealpha($im, 255, 255, 255, 96));
            $tmp = tempnam(sys_get_temp_dir(), 'demo').'.jpg';
            imagejpeg($im, $tmp, 82);
            $m = $media->store($tmp, 'proba-'.$label.'.jpg', ['alt' => 'Imagine de probă: '.$label, 'caption' => 'PROBĂ — se înlocuiește cu fotografia autentică']);
            @unlink($tmp);

            return $m;
        };

        // Fotografii de referință decupate din capturile de ecran — înlocuite cu fotografiile originale primite de la operator (storage/app/referinta, în afara Git).
        $ref = function (string $name, string $hex, int $w = 1600, int $h = 1200) use ($media, $img) {
            $file = storage_path('app/referinta/'.$name.'.jpg');
            if (! is_file($file)) {
                return $img($name, $hex, $w, $h);
            }

            return $media->store($file, 'referinta-'.$name.'.jpg', ['alt' => '', 'caption' => null, 'credit' => 'de confirmat (fotografii primite de la operator)']);
        };

        $admin = User::firstOrCreate(['email' => 'admin@example.test'], ['name' => 'Admin Probă', 'password' => 'Parola-de-proba-1', 'active' => true]);
        $manager = User::firstOrCreate(['email' => 'manager@example.test'], ['name' => 'Manager Probă', 'password' => 'Parola-de-proba-1', 'active' => true]);
        $admin->roles()->syncWithoutDetaching([Role::where('code', 'administrator')->value('id')]);
        $manager->roles()->syncWithoutDetaching([Role::where('code', 'manager')->value('id')]);

        foreach (Location::orderBy('sort')->get() as $i => $l) {
            $l->update(['public_status' => 'publicat', 'commercial_status' => $i < 3 ? 'activ' : 'neverificat', 'schedule_confirmed' => $i < 2,
                'address' => $l->address ?? '[adresă de probă]', 'maps_url' => 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode('Gelateria da Michele '.$l->name.' Târgu Mureș'),
                'landmarks' => '[PROBĂ] Repere de completat după verificarea în teren.']);
            if ($i < 2) {
                foreach (range(1, 7) as $d) {
                    $l->hours()->updateOrCreate(['weekday' => $d], ['closed' => false, 'opens' => '09:00', 'closes' => '22:00']);
                }
            }
            if (! $l->media()->exists()) {
                // Atribuirea fotografie → locație este provizorie și trebuie confirmată de operator.
                $l->media()->attach($ref('loc-'.($i + 1).'-a', '#7d8f5a')->id, ['sort' => 0]);
                $l->media()->attach($ref('loc-'.($i + 1).'-b', '#6f86a0')->id, ['sort' => 1]);
            }
        }
        foreach (Flavor::all() as $f) {
            $f->update(['status' => 'publicat', 'description' => '[PROBĂ] Descriere de completat din materialele reale.', ]); // fără fotografie: nu se atribuie imagini unei arome fără confirmare
        }
        app(AvailabilityService::class)->publish(Location::where('slug', 'piata-teatrului')->first(), Flavor::limit(6)->pluck('id')->all(), $admin->id);

        $pages = app(PageService::class);
        $lab = $ref('laborator', '#b08a5e');
        $mk = function (string $path, string $title, array $sections) use ($pages, $admin) {
            $page = Page::firstOrCreate(['path' => $path], ['title' => $title]);
            if (! $page->published_version_id) {
                $pages->publish($pages->saveDraft($page, ['title' => $title, 'seo_title' => null, 'seo_description' => null, 'sections' => $sections], $admin->id, 'import'));
            }
        };
        $t = fn (string $s) => ['type' => 'text', 'text' => '[TEXT DE PROBĂ] '.$s];
        $mk('/despre-noi', 'Povestea noastră', [$t('Aici va apărea integral povestea gelateriei, preluată din site-ul existent.'), $t('Al doilea paragraf al poveștii.')]);
        $mk('/cum-producem', 'Cum producem?', [
            ['type' => 'image', 'media_id' => $lab->id, 'alt' => 'Imagine de probă: laborator'],
            ['type' => 'steps', 'items' => [
                ['title' => '[PROBĂ] Etapa 1', 'text' => 'Etapele reale de producție se preiau din materialele existente; nu se inventează metode.', 'media_id' => $ref('etapa-1', '#c9a57a')->id],
                ['title' => '[PROBĂ] Etapa 2', 'text' => 'Text de completat.', 'media_id' => $ref('etapa-2', '#a9b46a')->id],
                ['title' => '[PROBĂ] Etapa 3', 'text' => 'Text de completat.', 'media_id' => $ref('etapa-3', '#e58a98')->id],
            ]],
        ]);
        $mk('/politica-de-confidentialitate', 'Politica de confidențialitate', [$t('Textul politicii se preia din site-ul existent și se revizuiește juridic.')]);
        $mk('/politica-cookie', 'Politica de cookie-uri', [$t('Textul politicii se preia din site-ul existent.')]);
        $g = Gallery::firstOrCreate(['slug' => 'galerie'], ['title' => 'Galerie']);
        if (! $g->items()->exists()) {
            foreach (array_merge(...array_fill(0, 4, ['#b9805a', '#7d8f5a', '#e58a98', '#6b422b', '#f0a437', '#7a5a9a'])) as $i => $c) {
                if ($i >= 6 && ! is_file(storage_path('app/referinta/galerie-'.($i + 1).'.jpg'))) {
                    break;
                }
                $g->items()->create(['media_id' => $ref('galerie-'.($i + 1), $c, 1600, 1100)->id, 'sort' => $i]);
            }
        }
        $set = fn (string $key, array $value) => \App\Domain\Content\Models\Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        if (! \App\Domain\Content\Models\Setting::find('hero')) {
            $set('hero', ['media_id' => $ref('hero', '#31506b', 2000, 1100)->id]);
            $set('acasa', ['since' => '2011', 'story_media' => [$ref('poveste-1', '#b9805a')->id, $ref('poveste-2', '#e58a98', 1100, 1200)->id], 'events_media' => [$ref('eveniment-1', '#7a5a9a', 1200, 1400)->id, $ref('eveniment-2', '#8a9a7a', 1200, 1200)->id]]);
            $set('organizatie', ['hours_text' => '[PROBĂ] Luni – Duminică: 9:00 – 22:00', 'email' => 'contact@example.test', 'facebook' => 'https://example.test/facebook', 'instagram' => 'https://example.test/instagram', 'tiktok' => 'https://example.test/tiktok', 'credit' => 'VITIM']);
        }
        $this->call(DemoCasaSeeder::class);
        PageService::flushPublicCache();
    }
}
