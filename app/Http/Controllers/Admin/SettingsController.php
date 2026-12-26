<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\SeasonalTheme;
use App\Domain\Content\Models\Setting;
use App\Domain\Content\Services\PageService;
use App\Domain\Content\Services\Site;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** Setările site-ului public, pe grupurile din Site::DEFAULTS. Fiecare grup se salvează separat. */
class SettingsController extends Controller
{
    public const GROUPS = ['organizatie' => 'Organizație', 'meniu' => 'Meniu', 'hero' => 'Prima secțiune (hero)', 'acasa' => 'Pagina principală',
        'scena' => 'Scena 3D', 'analytics' => 'Analiză și verificări', 'crm' => 'CRM'];

    public function index(Request $request, Site $site)
    {
        $values = [];
        foreach (array_keys(self::GROUPS) as $g) {
            $values[$g] = $site->get($g);
        }

        return view('admin.settings.index', ['groups' => self::GROUPS, 'values' => $values, 'canEdit' => $request->user()->allows('setari.editeaza'),
            'failed' => $request->session()->getOldInput('_group')]);
    }

    public function save(Request $request, Site $site, string $group)
    {
        abort_unless(isset(self::GROUPS[$group]), 404);
        $image = fn (bool $required = false) => [$required ? 'required' : 'nullable', 'integer', function ($attr, $value, $fail) {
            if ($value && ! Media::where('id', $value)->where('mime', 'like', 'image/%')->exists()) {
                $fail('Fișierul #'.$value.' nu există în biblioteca media sau nu este o imagine.');
            }
        }];
        $link = ['nullable', 'string', 'max:500', 'regex:#^https?://[^\s]+$#i'];
        $rules = match ($group) {
            'organizatie' => [
                'name' => 'required|string|max:120', 'legal_name' => 'nullable|string|max:200', 'email' => 'nullable|email|max:200', 'phone' => 'nullable|string|max:40',
                'city' => 'required|string|max:120', 'facebook' => $link, 'instagram' => $link, 'tiktok' => $link, 'review_url' => $link,
                'logo_media_id' => $image(), 'social_media_id' => $image(), 'credit' => 'nullable|string|max:120', 'credit_url' => $link, 'hours_text' => 'nullable|string|max:300',
            ],
            'meniu' => [
                'rows' => 'required|array|max:30', 'rows.*.label' => 'nullable|string|max:60', 'rows.*.pos' => 'nullable|integer|min:0|max:999',
                'rows.*.href' => ['nullable', 'string', 'max:300', 'regex:#^(/[^\s]*|https?://[^\s]+)$#i'],
            ],
            'hero' => ['title' => 'required|string|max:120', 'text' => 'nullable|string|max:300', 'media_id' => $image()],
            'acasa' => [
                'statement_eyebrow' => 'nullable|string|max:120', 'statement' => 'nullable|string|max:300', 'since' => 'nullable|integer|between:1900,'.date('Y'),
                'story_eyebrow' => 'nullable|string|max:120', 'events_eyebrow' => 'nullable|string|max:160', 'events_text' => 'nullable|string|max:500',
                'story_media' => 'array|max:2', 'story_media.*' => $image(), 'events_media' => 'array|max:2', 'events_media.*' => $image(),
            ],
            'scena' => [
                'enabled' => 'nullable|boolean', 'cone_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'cone_height' => 'required|numeric|between:0.5,2',
                'cone_width' => 'required|numeric|between:0.5,2', 'waffle_density' => 'required|numeric|between:0.5,2', 'scoop_size' => 'required|numeric|between:0.5,2',
                'scoops' => 'required|integer|between:1,3', 'waffle_pattern' => 'required|in:patrat,romb', 'sleeve' => 'nullable|boolean',
                'sleeve_height' => 'required|numeric|between:0.3,0.75', 'sleeve_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'sleeve_band_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            ],
            'analytics' => [
                'ga4_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'], 'gsc_verification' => ['nullable', 'regex:/^[A-Za-z0-9_\-]{10,100}$/'],
                'bing_verification' => ['nullable', 'regex:/^[A-Za-z0-9]{10,100}$/'],
            ],
            'crm' => ['retention_months' => 'required|integer|between:1,120'],
        };
        $names = ['name' => 'nume', 'legal_name' => 'denumire juridică', 'city' => 'localitate', 'phone' => 'telefon', 'review_url' => 'link recenzii', 'credit_url' => 'link realizator',
            'hours_text' => 'text program', 'title' => 'titlu', 'text' => 'text', 'cone_color' => 'culoarea cornetului', 'cone_height' => 'înălțimea cornetului', 'cone_width' => 'lățimea cornetului',
            'waffle_density' => 'densitatea vafei', 'scoop_size' => 'mărimea cupei', 'scoops' => 'număr de cupe', 'waffle_pattern' => 'modelul vafei', 'sleeve_height' => 'înălțimea manșonului', 'sleeve_color' => 'culoarea manșonului', 'sleeve_band_color' => 'culoarea benzii', 'ga4_id' => 'ID Google Analytics 4', 'gsc_verification' => 'cod Google Search Console',
            'bing_verification' => 'cod Bing', 'retention_months' => 'perioada de păstrare', 'since' => 'anul înființării', 'statement' => 'declarație', 'rows.*.href' => 'legătură', 'rows.*.label' => 'etichetă'];
        // Zecimalele pot fi scrise cu virgulă.
        foreach (['cone_height', 'cone_width', 'waffle_density', 'scoop_size', 'sleeve_height'] as $k) {
            if ($group === 'scena' && is_string($request->input($k))) {
                $request->merge([$k => str_replace(',', '.', $request->input($k))]);
            }
        }
        $v = validator($request->all(), $rules, ['regex' => 'Câmpul :attribute nu are formatul așteptat.'], $names);
        if ($v->fails()) {
            return redirect()->to(route('admin.settings.index').'#'.$group)->withErrors($v)->withInput($request->except('_token') + ['_group' => $group]);
        }
        $d = $v->validated();

        $value = match ($group) {
            'meniu' => collect($d['rows'])->filter(fn ($r) => trim((string) ($r['label'] ?? '')) !== '' && trim((string) ($r['href'] ?? '')) !== '')
                ->values()->sortBy(fn ($r, $i) => [(int) ($r['pos'] ?? 999), $i])->map(fn ($r) => [trim($r['label']), trim($r['href'])])->values()->all(),
            'organizatie', 'hero' => collect($d)->map(fn ($x, $k) => str_ends_with($k, 'media_id') ? ($x ? (int) $x : null) : ($x === null || $x === '' ? null : $x))->all(),
            'acasa' => ['statement_eyebrow' => $d['statement_eyebrow'] ?? null, 'statement' => $d['statement'] ?? null, 'since' => isset($d['since']) ? (int) $d['since'] : null,
                'story_eyebrow' => $d['story_eyebrow'] ?? null, 'events_eyebrow' => $d['events_eyebrow'] ?? null, 'events_text' => $d['events_text'] ?? null,
                'story_media' => array_values(array_map('intval', array_filter($d['story_media'] ?? []))), 'events_media' => array_values(array_map('intval', array_filter($d['events_media'] ?? [])))],
            'scena' => ['enabled' => $request->boolean('enabled'), 'cone_color' => strtolower($d['cone_color']), 'cone_height' => (float) $d['cone_height'], 'cone_width' => (float) $d['cone_width'],
                'waffle_density' => (float) $d['waffle_density'], 'scoop_size' => (float) $d['scoop_size'], 'scoops' => (int) $d['scoops'], 'waffle_pattern' => $d['waffle_pattern'],
                'sleeve' => $request->boolean('sleeve'), 'sleeve_height' => (float) $d['sleeve_height'], 'sleeve_color' => strtolower($d['sleeve_color']), 'sleeve_band_color' => strtolower($d['sleeve_band_color'])],
            'analytics' => ['ga4_id' => $d['ga4_id'] ?? null, 'gsc_verification' => $d['gsc_verification'] ?? null, 'bing_verification' => $d['bing_verification'] ?? null],
            'crm' => ['retention_months' => (int) $d['retention_months']],
        };
        if ($group === 'meniu' && ! $value) {
            return redirect()->to(route('admin.settings.index').'#meniu')->withErrors(['rows' => 'Meniul are nevoie de cel puțin un rând complet (etichetă și legătură).'])
                ->withInput($request->except('_token') + ['_group' => $group]);
        }
        $before = $site->get($group);
        Setting::updateOrCreate(['key' => $group], ['value' => $value]);
        Audit::log('setari.'.$group, null, ['inainte' => $before, 'dupa' => $value]);
        PageService::flushPublicCache();

        return redirect()->to(route('admin.settings.index').'#'.$group)->with('status', 'Setările „'.self::GROUPS[$group].'” au fost salvate.');
    }

    /** Legătură semnată (o oră) către pagina principală afișată cu tema aleasă, chiar dacă tema nu este validată sau în interval. */
    public function previewTheme(SeasonalTheme $theme)
    {
        return redirect()->away(URL::temporarySignedRoute('site.theme-preview', now()->addHour(), ['code' => $theme->code]));
    }
}
