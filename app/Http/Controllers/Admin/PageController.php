<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\PageVersion;
use App\Domain\Content\Services\PageService;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** Pagini CMS: fiecare salvare este o versiune nouă (ciornă); publicarea este un pas separat, cu permisiune separată. */
class PageController extends Controller
{
    public const TYPES = ['heading' => 'Titlu', 'text' => 'Text', 'list' => 'Listă', 'button' => 'Buton', 'image' => 'Imagine',
        'faq' => 'Întrebări frecvente', 'steps' => 'Pași', 'video' => 'Video'];

    /** Căi ocupate de rutele fixe ale site-ului sau ale aplicației: o pagină CMS nu le poate lua. */
    private const RESERVED = ['admin', 'media', 'build', 'previzualizare', 'previzualizare-tema', 'up', 'install.php', 'robots.txt', 'sitemap.xml', 'storage'];

    public function __construct(private PageService $pages)
    {
    }

    public function index(Request $request)
    {
        $q = Page::query()->with('published')->withMax('versions as last_version', 'version')->orderBy('path');
        if (($term = trim((string) $request->query('q'))) !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('path', 'like', $like));
        }
        $pages = $q->paginate(40)->withQueryString();
        $scheduled = PageVersion::whereIn('page_id', $pages->pluck('id'))->where('status', 'programat')->get()->groupBy('page_id');

        return view('admin.pages.index', ['pages' => $pages, 'scheduled' => $scheduled]);
    }

    public function create()
    {
        return view('admin.pages.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:255', 'path' => ['required', 'string', 'max:255', 'regex:#^/([a-z0-9\-]+(/[a-z0-9\-]+)*)?$#']], [
            'path.regex' => 'Calea începe cu „/” și conține doar litere mici, cifre și cratime (ex. /despre-noi).',
        ]);
        if (in_array(explode('/', ltrim($data['path'], '/'))[0], self::RESERVED, true)) {
            return back()->withInput()->withErrors(['path' => 'Această cale este rezervată aplicației.']);
        }
        if (Page::where('path', $data['path'])->exists()) {
            return back()->withInput()->withErrors(['path' => 'Există deja o pagină cu această cale.']);
        }
        $page = Page::create(['path' => $data['path'], 'title' => $data['title']]);
        $this->pages->saveDraft($page, ['title' => $data['title'], 'seo_title' => null, 'seo_description' => null, 'sections' => []], $request->user()->id);
        Audit::log('pagini.creat', $page, ['path' => $page->path, 'title' => $page->title]);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Pagina a fost creată ca ciornă. Adăugați secțiuni și salvați.');
    }

    public function edit(Request $request, Page $page)
    {
        $versions = $page->versions()->orderByDesc('version')->get();
        $current = $request->query('versiune') ? $versions->firstWhere('id', (int) $request->query('versiune')) : $versions->first();
        abort_if($request->query('versiune') && ! $current, 404);
        $content = $current?->content ?? ['title' => $page->title, 'sections' => []];
        // După o operație pe secțiuni (adaugă / mută / elimină), formularul revine cu datele nesalvate.
        $sections = $request->session()->hasOldInput('sections_present') ? (array) $request->old('sections', []) : ($content['sections'] ?? []);
        $sections = array_values(array_filter($sections, fn ($s) => is_array($s) && isset(self::TYPES[$s['type'] ?? ''])));
        $ids = collect($sections)->flatMap(fn ($s) => array_merge([$s['media_id'] ?? null], array_column(array_filter($s['items'] ?? [], 'is_array'), 'media_id')))->filter();
        $shas = collect($sections)->pluck('sha256')->filter();
        $users = \App\Models\User::whereIn('id', $versions->pluck('created_by')->filter()->unique())->pluck('name', 'id');

        return view('admin.pages.edit', [
            'page' => $page, 'versions' => $versions, 'current' => $current, 'content' => $content, 'sections' => $sections, 'users' => $users,
            'media' => Media::whereIn('id', $ids)->orWhereIn('sha256', $shas)->get(),
            'unsaved' => $request->session()->hasOldInput('sections_present'),
            'canEdit' => $request->user()->allows('continut.editeaza'), 'canPublish' => $request->user()->allows('continut.publica'),
        ]);
    }

    /** Salvează o ciornă nouă sau aplică o operație pe lista de secțiuni (fără JavaScript). */
    public function save(Request $request, Page $page)
    {
        $request->validate([
            'title' => 'required|string|max:255', 'seo_title' => 'nullable|string|max:255', 'seo_description' => 'nullable|string|max:500',
            'sections' => 'nullable|array|max:200', 'sections.*.type' => 'required|in:'.implode(',', array_keys(self::TYPES)), 'op' => 'nullable|string|max:40',
        ]);
        $sections = array_values((array) $request->input('sections', []));
        [$op, $arg] = array_pad(explode(':', (string) $request->input('op'), 2), 2, null);

        if ($op && $op !== 'save') {
            $i = (int) $arg;
            if ($op === 'add' && isset(self::TYPES[$arg])) {
                $sections[] = ['type' => $arg];
            } elseif ($op === 'remove' && isset($sections[$i])) {
                array_splice($sections, $i, 1);
            } elseif ($op === 'up' && $i > 0 && isset($sections[$i])) {
                [$sections[$i - 1], $sections[$i]] = [$sections[$i], $sections[$i - 1]];
            } elseif ($op === 'down' && isset($sections[$i + 1])) {
                [$sections[$i + 1], $sections[$i]] = [$sections[$i], $sections[$i + 1]];
            }
            // „row” (rând nou în întrebări / pași) nu schimbă nimic: reafișarea adaugă singură un rând gol.
            $input = ['sections' => $sections, 'sections_present' => 1] + $request->only('title', 'seo_title', 'seo_description');

            return redirect()->to(route('admin.pages.edit', $page).'#sectiuni')->withInput($input);
        }

        [$clean, $errors] = $this->normalize($sections);
        if ($errors) {
            return redirect()->to(route('admin.pages.edit', $page).'#sectiuni')
                ->withInput(['sections' => $sections, 'sections_present' => 1] + $request->only('title', 'seo_title', 'seo_description'))->withErrors($errors);
        }
        $content = ['title' => trim($request->input('title')), 'seo_title' => $request->input('seo_title') ?: null,
            'seo_description' => $request->input('seo_description') ?: null, 'sections' => $clean];
        $version = $this->pages->saveDraft($page, $content, $request->user()->id); // marchează pagina ca editată local
        Audit::log('pagini.ciorna', $page, ['version' => $version->version, 'sections' => count($clean)]);

        return redirect()->route('admin.pages.edit', $page)->with('status', "Ciorna a fost salvată ca versiunea {$version->version}. Site-ul public nu s-a schimbat.");
    }

    /**
     * Aduce secțiunile trimise din formular la forma stocată (aceeași pe care o afișează site-ul).
     *
     * @return array{0: array, 1: array<string, string>}
     */
    private function normalize(array $sections): array
    {
        $out = [];
        $errors = [];
        $str = fn ($v, int $max = 20000) => mb_substr(trim((string) (is_scalar($v) ? $v : '')), 0, $max);
        $mediaId = fn ($v) => ($id = (int) (is_scalar($v) ? $v : 0)) > 0 ? $id : null;
        $link = fn (string $v) => $v === '' || preg_match('#^(/|https?://|mailto:|tel:|\#)#i', $v);
        $wanted = [];
        foreach ($sections as $n => $s) {
            $type = $s['type'] ?? '';
            $label = 'Secțiunea '.($n + 1).' ('.(self::TYPES[$type] ?? '?').')';
            $c = ['type' => $type];
            if (! empty($s['source']) && is_string($s['source'])) {
                $c['source'] = $s['source']; // păstrează legătura cu blocul importat
            }
            switch ($type) {
                case 'heading':
                    $c += ['level' => min(max((int) ($s['level'] ?? 2), 2), 4), 'text' => $str($s['text'] ?? '', 300)];
                    if ($c['text'] === '') {
                        $errors["s$n"] = "$label: completați textul.";
                    }
                    break;
                case 'text':
                    $c['text'] = str_replace("\r\n", "\n", $str($s['text'] ?? ''));
                    if ($c['text'] === '') {
                        $errors["s$n"] = "$label: completați textul sau eliminați secțiunea.";
                    }
                    break;
                case 'list':
                    $items = is_array($s['items'] ?? null) ? $s['items'] : preg_split('/\R/', (string) ($s['items'] ?? ''));
                    $c += ['ordered' => ! empty($s['ordered']), 'items' => array_values(array_filter(array_map(fn ($i) => $str($i, 1000), $items), fn ($i) => $i !== ''))];
                    if (! $c['items']) {
                        $errors["s$n"] = "$label: adăugați cel puțin un element (câte unul pe rând).";
                    }
                    break;
                case 'button':
                    $c += ['text' => $str($s['text'] ?? '', 120), 'href' => $str($s['href'] ?? '', 700)];
                    if ($c['text'] === '' || $c['href'] === '' || ! $link($c['href'])) {
                        $errors["s$n"] = "$label: completați textul și o legătură care începe cu „/”, „https://”, „mailto:” sau „tel:”.";
                    }
                    break;
                case 'image':
                    $c += ['media_id' => $mediaId($s['media_id'] ?? null), 'alt' => $str($s['alt'] ?? '', 500) ?: null,
                        'caption' => $str($s['caption'] ?? '', 500) ?: null, 'credit' => $str($s['credit'] ?? '', 255) ?: null];
                    // Imaginile importate sunt legate prin SHA-256 până când editorul alege explicit un fișier.
                    if (! $c['media_id'] && preg_match('/^[a-f0-9]{64}$/', (string) ($s['sha256'] ?? ''))) {
                        $c['sha256'] = $s['sha256'];
                    }
                    if (! $c['media_id'] && empty($c['sha256'])) {
                        $errors["s$n"] = "$label: alegeți o imagine din bibliotecă.";
                    }
                    $wanted[$n] = $c['media_id'];
                    break;
                case 'video':
                    $c += ['media_id' => $mediaId($s['media_id'] ?? null), 'poster' => $str($s['poster'] ?? '', 700) ?: null, 'caption' => $str($s['caption'] ?? '', 500) ?: null];
                    if (! $c['media_id']) {
                        $errors["s$n"] = "$label: alegeți un fișier video din bibliotecă.";
                    } elseif ($c['poster'] && ! preg_match('#^(/|https?://)#i', $c['poster'])) {
                        $errors["s$n"] = "$label: adresa imaginii de copertă trebuie să înceapă cu „/” sau „https://”.";
                    }
                    $wanted[$n] = $c['media_id'];
                    break;
                case 'faq':
                    $c['items'] = [];
                    foreach ((array) ($s['items'] ?? []) as $it) {
                        $q = $str($it['q'] ?? '', 500);
                        $a = $str($it['a'] ?? '', 5000);
                        if ($q !== '' || $a !== '') {
                            $c['items'][] = ['q' => $q, 'a' => $a];
                            if ($q === '' || $a === '') {
                                $errors["s$n"] = "$label: fiecare rând are nevoie de întrebare și de răspuns.";
                            }
                        }
                    }
                    if (! $c['items']) {
                        $errors["s$n"] ??= "$label: adăugați cel puțin o întrebare.";
                    }
                    break;
                case 'steps':
                    $c['items'] = [];
                    foreach ((array) ($s['items'] ?? []) as $k => $it) {
                        $t = $str($it['title'] ?? '', 300);
                        $x = $str($it['text'] ?? '', 5000);
                        $m = $mediaId($it['media_id'] ?? null);
                        if ($t !== '' || $x !== '' || $m) {
                            $c['items'][] = ['title' => $t, 'text' => $x, 'media_id' => $m];
                            $wanted["$n.$k"] = $m;
                            if ($t === '') {
                                $errors["s$n"] = "$label: fiecare pas are nevoie de titlu.";
                            }
                        }
                    }
                    if (! $c['items']) {
                        $errors["s$n"] ??= "$label: adăugați cel puțin un pas.";
                    }
                    break;
                default:
                    continue 2;
            }
            $out[] = $c;
        }
        $wanted = array_filter($wanted);
        $found = $wanted ? Media::whereIn('id', $wanted)->get()->keyBy('id') : collect();
        foreach ($wanted as $key => $id) {
            $n = (int) $key;
            $m = $found->get($id);
            $video = ($sections[$n]['type'] ?? '') === 'video';
            if (! $m) {
                $errors["s$n"] = 'Secțiunea '.($n + 1).": fișierul #$id nu există în biblioteca media.";
            } elseif ($video ? ! str_starts_with($m->mime, 'video/') : ! $m->isImage()) {
                $errors["s$n"] = 'Secțiunea '.($n + 1).": fișierul #$id nu este ".($video ? 'un video.' : 'o imagine.');
            }
        }

        return [$out, $errors];
    }

    private function own(Page $page, PageVersion $version): void
    {
        abort_unless($version->page_id === $page->id, 404);
    }

    /** Legătură semnată, valabilă 24 de ore, către versiunea aleasă — poate fi trimisă și cuiva fără cont. */
    public function preview(Page $page, PageVersion $version)
    {
        $this->own($page, $version);

        return redirect()->away(URL::temporarySignedRoute('site.preview', now()->addDay(), ['version' => $version->id]));
    }

    public function restore(Request $request, Page $page, PageVersion $version)
    {
        $this->own($page, $version);
        $new = $this->pages->saveDraft($page, $version->content, $request->user()->id);
        Audit::log('pagini.restaurat', $page, ['from_version' => $version->version, 'version' => $new->version]);

        return redirect()->route('admin.pages.edit', $page)->with('status', "Versiunea {$version->version} a fost restaurată ca ciornă nouă (versiunea {$new->version}). Site-ul public nu s-a schimbat.");
    }

    public function publish(Request $request, Page $page, PageVersion $version)
    {
        $this->own($page, $version);
        $this->pages->publish($version);
        Audit::log('pagini.publicat', $page, ['version' => $version->version]);

        return redirect()->route('admin.pages.edit', $page)->with('status', "Versiunea {$version->version} este acum publică.");
    }

    public function schedule(Request $request, Page $page, PageVersion $version)
    {
        $this->own($page, $version);
        $data = $request->validate(['publish_at' => 'required|date_format:Y-m-d\TH:i'], ['publish_at.*' => 'Alegeți data și ora publicării.']);
        // Ora introdusă este ora României; în baza de date se păstrează în fusul aplicației.
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['publish_at'], 'Europe/Bucharest')->setTimezone(config('app.timezone'));
        if ($at->lessThanOrEqualTo(now())) {
            return back()->withErrors(['publish_at' => 'Momentul publicării trebuie să fie în viitor. Pentru publicare imediată folosiți „Publică acum”.']);
        }
        if ($version->status === 'publicat') {
            return back()->withErrors(['publish_at' => 'Această versiune este deja publică.']);
        }
        $this->pages->schedule($version, $at);
        Audit::log('pagini.programat', $page, ['version' => $version->version, 'publish_at' => $at->toIso8601String()]);

        return redirect()->route('admin.pages.edit', $page)->with('status', "Versiunea {$version->version} va fi publicată la ".$at->setTimezone('Europe/Bucharest')->format('d.m.Y H:i').'.');
    }

    public function unschedule(Page $page, PageVersion $version)
    {
        $this->own($page, $version);
        abort_unless($version->status === 'programat', 409);
        $version->update(['status' => 'ciorna', 'publish_at' => null]);
        Audit::log('pagini.programare_anulata', $page, ['version' => $version->version]);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Programarea a fost anulată.');
    }

    public function unpublish(Page $page)
    {
        $this->pages->unpublish($page);
        Audit::log('pagini.retras', $page, ['path' => $page->path]);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Pagina a fost retrasă de pe site. Versiunile rămân în istoric.');
    }
}
