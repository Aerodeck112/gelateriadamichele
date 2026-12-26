<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\SeasonalTheme;
use App\Domain\Content\Models\Setting;
use Illuminate\Support\Facades\Schema;

/** Date comune site-ului public: organizație, meniu, temă sezonieră, setările scenei 3D. */
class Site
{
    private ?array $settings = null;

    public const DEFAULTS = [
        'organizatie' => ['name' => 'Gelateria da Michele', 'legal_name' => 'Gelateria da Michele SRL', 'email' => null, 'phone' => null, 'city' => 'Târgu Mureș',
            'facebook' => null, 'instagram' => null, 'tiktok' => null, 'review_url' => null, 'logo_media_id' => null, 'social_media_id' => null, 'credit' => null, 'credit_url' => null, 'hours_text' => null],
        'meniu' => [['Acasă', '/'], ['Locații', '/locatii'], ['Galerie', '/galerie'], ['Despre noi', '/despre-noi'], ['Cum producem?', '/cum-producem'], ['Arome', '/arome'], ['Evenimente', '/evenimente'], ['Contact', '/contact']],
        'hero' => ['title' => 'Gelateria da Michele', 'text' => 'Înghețată artizanală în Târgu Mureș', 'media_id' => null],
        // Pagina principală: fotografiile secțiunilor „Povestea noastră” și „Evenimente” (câte două, suprapuse / alăturate).
        'acasa' => ['story_eyebrow' => 'Gelateria da Michele', 'story_media' => [], 'events_eyebrow' => 'Gelateria da Michele, parte a evenimentului tău',
            'events_text' => 'Spuneți-ne data, localitatea și numărul de invitați, iar noi revenim cu o ofertă.', 'events_media' => [],
            'statement_eyebrow' => 'Producător de înghețată naturală', 'statement' => 'Gelato italian artizanal, făcut în Târgu Mureș.', 'since' => null],
        // Scena 3D: parametri reglabili pentru a apropia cornetul și cupa de produsul real.
        // Cornetul 3D, modelat după produsul real. Pe lângă cheile editabile din admin, scena mai citește:
        // waffle_pattern (patrat|romb), sleeve (manșonul de hârtie), sleeve_height (cât din cornet acoperă),
        // sleeve_color și sleeve_band_color (hârtia și banda închisă).
        'scena' => ['enabled' => true, 'cone_color' => '#d9a866', 'cone_height' => 1.0, 'cone_width' => 1.0, 'waffle_density' => 1.0, 'scoop_size' => 1.0, 'scoops' => 1,
            'waffle_pattern' => 'patrat', 'sleeve' => true, 'sleeve_height' => 0.55, 'sleeve_color' => '#f8f6f1', 'sleeve_band_color' => '#1f1b1a'],
        'analytics' => ['ga4_id' => null, 'gsc_verification' => null, 'bing_verification' => null],
        'crm' => ['retention_months' => 36],
    ];

    public function get(string $key): array
    {
        if ($this->settings === null) {
            $this->settings = Schema::hasTable('settings') ? Setting::all()->mapWithKeys(fn ($s) => [$s->key => $s->value ?? []])->all() : [];
        }
        $default = self::DEFAULTS[$key] ?? [];

        return array_is_list($default) ? ($this->settings[$key] ?? $default) : array_merge($default, $this->settings[$key] ?? []);
    }

    /** Tema apare numai dacă este validată și în interval; în afara lui, site-ul revine automat la tema de bază. */
    public function theme(?string $previewCode = null): ?SeasonalTheme
    {
        if ($previewCode) {
            return SeasonalTheme::where('code', $previewCode)->first();
        }
        $today = now()->toDateString();

        return SeasonalTheme::where('approved', true)->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->orderByDesc('starts_on')->first();
    }

    public function media(?int $id): ?Media
    {
        return $id ? Media::find($id) : null;
    }
}
