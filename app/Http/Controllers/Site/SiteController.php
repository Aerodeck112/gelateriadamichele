<?php

namespace App\Http\Controllers\Site;

use App\Domain\Content\Models\Flavor;
use App\Domain\Content\Models\Gallery;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\PageVersion;
use App\Domain\Content\Models\Redirect;
use App\Domain\Content\Services\AvailabilityService;
use App\Domain\Content\Services\Site;
use App\Domain\Locations\Models\Location;
use App\Domain\Locations\Services\OpeningHours;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class SiteController extends Controller
{
    public function __construct(private Site $site, private OpeningHours $hours, private AvailabilityService $availability)
    {
    }

    private function published()
    {
        return Location::where('public_status', 'publicat')->with('hours', 'exceptions', 'media')->orderBy('sort')->get()
            ->each(fn (Location $l) => $l->setAttribute('open', $this->hours->status($l)));
    }

    /** Conținutul publicat al unei pagini CMS, cu imaginile rezolvate. */
    private function content(string $path, ?PageVersion $version = null): ?array
    {
        $version ??= Page::where('path', $path)->first()?->published;
        if (! $version) {
            return null;
        }
        $c = $version->content;
        $shas = collect($c['sections'] ?? [])->pluck('sha256')->filter();
        $ids = collect($c['sections'] ?? [])->flatMap(fn ($s) => array_merge([$s['media_id'] ?? null], array_column($s['items'] ?? [], 'media_id')))->filter();
        $media = Media::whereIn('sha256', $shas)->orWhereIn('id', $ids)->get();
        $c['sections'] = collect($c['sections'] ?? [])->map(function ($s) use ($media) {
            $s['media'] = $media->first(fn ($m) => $m->id === ($s['media_id'] ?? null) || ($m->sha256 === ($s['sha256'] ?? '-')));
            if (in_array($s['type'], ['steps', 'gallery'], true)) {
                $s['items'] = array_map(fn ($i) => is_array($i) ? $i + ['media' => $media->firstWhere('id', $i['media_id'] ?? 0)] : $i, $s['items'] ?? []);
            }

            return $s;
        })->all();

        return $c;
    }

    private function view(string $view, array $data, Request $request)
    {
        $theme = $this->site->theme($request->attributes->get('preview_theme'));

        return response()->view($view, $data + ['site' => $this->site, 'theme' => $theme, 'org' => $this->site->get('organizatie'), 'footerLocations' => $this->published()]);
    }

    public function home(Request $request)
    {
        $locations = $this->published();
        $flavors = Flavor::where('status', 'publicat')->with('media')->orderBy('sort')->get();

        return $this->view('site.home', [
            'page' => $this->content('/'), 'locations' => $locations, 'flavors' => $flavors,
            'today' => $locations->mapWithKeys(fn ($l) => [$l->id => $this->availability->forLocation($l)]),
            'production' => $this->content('/cum-producem'), 'story' => $this->content('/despre-noi'),
            'gallery' => Gallery::with('items.media')->orderBy('sort')->first(),
            'meta' => ['title' => null, 'description' => null, 'path' => '/'],
        ], $request);
    }

    public function locations(Request $request)
    {
        return $this->view('site.locations', ['locations' => $this->published(), 'page' => $this->content('/locatii'),
            'meta' => ['title' => 'Locații', 'path' => '/locatii', 'crumbs' => [['Locații', '/locatii']]]], $request);
    }

    public function location(Request $request, string $slug)
    {
        $location = $this->published()->firstWhere('slug', $slug) ?? abort(404);

        return $this->view('site.location', ['location' => $location, 'today' => $this->availability->forLocation($location),
            'meta' => ['title' => $location->name, 'path' => '/locatii/'.$slug, 'crumbs' => [['Locații', '/locatii'], [$location->name, '/locatii/'.$slug]]]], $request);
    }

    public function flavors(Request $request)
    {
        return $this->view('site.flavors', ['flavors' => Flavor::where('status', 'publicat')->with('media')->orderBy('sort')->get(), 'page' => $this->content('/arome'),
            'meta' => ['title' => 'Arome', 'path' => '/arome', 'crumbs' => [['Arome', '/arome']]]], $request);
    }

    public function gallery(Request $request)
    {
        return $this->view('site.gallery', ['galleries' => Gallery::with('items.media')->orderBy('sort')->get(), 'page' => $this->content('/galerie'),
            'meta' => ['title' => 'Galerie', 'path' => '/galerie', 'crumbs' => [['Galerie', '/galerie']]]], $request);
    }

    /** Pagini CMS, apoi redirecționări, apoi 404 real. */
    public function page(Request $request, ?string $path = null)
    {
        $raw = '/'.ltrim($request->getPathInfo(), '/');
        $path = '/'.trim($raw, '/');
        if ($content = $this->content($path)) {
            if ($raw !== $path) {
                return redirect($path, 301);
            }

            return $this->view('site.page', ['page' => $content, 'meta' => ['title' => $content['seo_title'] ?? $content['title'], 'description' => $content['seo_description'] ?? null,
                'path' => $path, 'crumbs' => [[$content['title'], $path]]]], $request);
        }
        $redirect = Redirect::whereIn('from_path', array_unique([$raw, $path, $path.'/']))->first();
        if ($redirect) {
            $redirect->increment('hits');

            return redirect($redirect->to_path, $redirect->code);
        }
        if ($raw !== $path && $path !== '/') {
            return redirect($path, 301); // rutele vechi cu „/” final duc direct la echivalent
        }
        abort(404);
    }

    public function preview(Request $request, PageVersion $version)
    {
        abort_unless($request->hasValidSignature(), 403);
        $content = $this->content('', $version);

        return $this->view('site.page', ['page' => $content, 'preview' => true, 'meta' => ['title' => 'Previzualizare: '.$content['title'], 'path' => $version->page->path, 'noindex' => true]], $request)
            ->header('X-Robots-Tag', 'noindex');
    }

    public function robots()
    {
        return response("User-agent: *\nDisallow: /admin\nDisallow: /previzualizare\nDisallow: /install.php\n\nSitemap: ".url('/sitemap.xml')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap()
    {
        $urls = collect([['/', null]]);
        foreach (['/locatii', '/arome', '/galerie', '/evenimente', '/contact'] as $p) {
            $urls->push([$p, null]);
        }
        Location::where('public_status', 'publicat')->get()->each(fn ($l) => $urls->push(['/locatii/'.$l->slug, $l->updated_at, $l->media ?? collect()]));
        Page::whereNotNull('published_version_id')->where('path', '<>', '/')->get()->each(fn ($p) => $urls->push([$p->path, $p->updated_at]));
        $images = Media::where('mime', 'like', 'image/%')->where('needs_review', false)->orderBy('id')->limit(1000)->get();

        return response()->view('site.sitemap', ['urls' => $urls->unique(fn ($u) => $u[0])->values(), 'images' => $images], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
