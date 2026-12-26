<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Content\Models\Gallery;
use App\Domain\Content\Models\GalleryItem;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Services\PageService;
use App\Domain\Locations\Models\Location;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Galerii foto și fotografiile locațiilor: liste ordonate de fișiere din biblioteca media. */
class GalleryController extends Controller
{
    public function index()
    {
        return view('admin.galleries.index', ['galleries' => Gallery::withCount('items')->orderBy('sort')->orderBy('id')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:255', 'slug' => 'nullable|alpha_dash|max:120', 'sort' => 'nullable|integer|min:0']);
        $slug = ($data['slug'] ?? '') ?: Str::slug($data['title']);
        if ($slug === '' || Gallery::where('slug', $slug)->exists()) {
            return back()->withInput()->withErrors(['slug' => 'Există deja o galerie cu acest identificator (sau identificatorul este gol).']);
        }
        $g = Gallery::create(['title' => $data['title'], 'slug' => $slug, 'sort' => $data['sort'] ?? ((int) Gallery::max('sort') + 1)]);
        Audit::log('galerii.creat', $g, $g->only('title', 'slug'));
        PageService::flushPublicCache();

        return redirect()->route('admin.galleries.show', $g)->with('status', 'Galeria a fost creată. Adăugați fotografii.');
    }

    public function show(Request $request, Gallery $gallery)
    {
        return view('admin.galleries.show', ['gallery' => $gallery, 'items' => $gallery->items()->with('media')->orderBy('sort')->orderBy('id')->get(),
            'canEdit' => $request->user()->allows('continut.editeaza')]);
    }

    public function update(Request $request, Gallery $gallery)
    {
        $data = $request->validate(['title' => 'required|string|max:255', 'sort' => 'required|integer|min:0']);
        $gallery->fill($data);
        $changes = $gallery->getDirty();
        $gallery->save();
        Audit::log('galerii.modificat', $gallery, $changes);
        PageService::flushPublicCache();

        return back()->with('status', 'Salvat.');
    }

    public function destroy(Gallery $gallery)
    {
        $count = $gallery->items()->count();
        $gallery->delete(); // elementele galeriei se șterg odată cu ea; fișierele rămân în biblioteca media
        Audit::log('galerii.sters', $gallery, $gallery->only('title', 'slug') + ['items' => $count]);
        PageService::flushPublicCache();

        return redirect()->route('admin.galleries.index')->with('status', 'Galeria a fost ștearsă. Fotografiile au rămas în biblioteca media.');
    }

    /** Lista de id-uri trimisă de selector („12” sau „12, 15 18”), redusă la imaginile care există. */
    private function images(Request $request): array
    {
        $request->validate(['media_ids' => 'required|string|max:2000'], ['media_ids.required' => 'Alegeți cel puțin o imagine.']);
        $ids = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,;]+/', $request->input('media_ids'))))));
        $found = Media::whereIn('id', $ids)->where('mime', 'like', 'image/%')->pluck('id')->all();

        return array_values(array_filter($ids, fn ($id) => in_array($id, $found, true)));
    }

    public function addItems(Request $request, Gallery $gallery)
    {
        $ids = $this->images($request);
        if (! $ids) {
            return back()->withErrors(['media_ids' => 'Niciunul dintre fișierele indicate nu este o imagine din bibliotecă.']);
        }
        $have = $gallery->items()->pluck('media_id')->all();
        $sort = (int) $gallery->items()->max('sort');
        $added = 0;
        foreach (array_diff($ids, $have) as $id) {
            $gallery->items()->create(['media_id' => $id, 'sort' => ++$sort, 'caption' => $added === 0 && count($ids) === 1 ? ($request->input('caption') ?: null) : null]);
            $added++;
        }
        Audit::log('galerii.fotografii_adaugate', $gallery, ['media_ids' => $ids, 'added' => $added]);
        PageService::flushPublicCache();

        return back()->with('status', $added ? "Fotografii adăugate: {$added}." : 'Fotografiile erau deja în galerie.');
    }

    public function updateItem(Request $request, Gallery $gallery, GalleryItem $item)
    {
        abort_unless($item->gallery_id === $gallery->id, 404);
        $op = $request->input('op');
        if (in_array($op, ['up', 'down'], true)) {
            $this->move($gallery->items()->orderBy('sort')->orderBy('id')->pluck('id')->all(), $item->id, $op,
                fn (int $id, int $sort) => GalleryItem::where('id', $id)->update(['sort' => $sort]));
        } else {
            $item->update($request->validate(['caption' => 'nullable|string|max:500']));
            Audit::log('galerii.legenda', $gallery, ['item' => $item->id, 'caption' => $item->caption]);
        }
        PageService::flushPublicCache();

        return redirect()->to(route('admin.galleries.show', $gallery).'#f'.$item->id)->with('status', 'Salvat.');
    }

    public function removeItem(Gallery $gallery, GalleryItem $item)
    {
        abort_unless($item->gallery_id === $gallery->id, 404);
        $item->delete();
        Audit::log('galerii.fotografie_eliminata', $gallery, ['media_id' => $item->media_id]);
        PageService::flushPublicCache();

        return back()->with('status', 'Fotografia a fost scoasă din galerie (rămâne în biblioteca media).');
    }

    /** Mută un element cu o poziție și renumerotează toată lista, ca ordinea să rămână fără goluri sau egalități. */
    private function move(array $orderedIds, int $id, string $op, callable $write): void
    {
        $i = array_search($id, $orderedIds, true);
        $j = $op === 'up' ? $i - 1 : $i + 1;
        if ($i === false || ! isset($orderedIds[$j])) {
            return;
        }
        [$orderedIds[$i], $orderedIds[$j]] = [$orderedIds[$j], $orderedIds[$i]];
        DB::transaction(function () use ($orderedIds, $write) {
            foreach ($orderedIds as $n => $rowId) {
                $write($rowId, $n + 1);
            }
        });
    }

    // ——— Fotografiile unei locații (tabela location_media) ———

    private function guardLocation(Request $request, Location $location, string $action): void
    {
        abort_unless($request->user()->allows('locatii.'.$action, $location->id), 403);
    }

    public function locationPhotos(Request $request, Location $location)
    {
        $this->guardLocation($request, $location, 'vede');
        $rows = DB::table('location_media')->where('location_id', $location->id)->orderBy('sort')->orderBy('id')->get();
        $media = Media::whereIn('id', $rows->pluck('media_id'))->get()->keyBy('id');

        return view('admin.galleries.location', ['location' => $location, 'rows' => $rows, 'media' => $media,
            'canEdit' => $request->user()->allows('locatii.editeaza', $location->id)]);
    }

    public function addLocationPhotos(Request $request, Location $location)
    {
        $this->guardLocation($request, $location, 'editeaza');
        $ids = $this->images($request);
        if (! $ids) {
            return back()->withErrors(['media_ids' => 'Niciunul dintre fișierele indicate nu este o imagine din bibliotecă.']);
        }
        $q = fn () => DB::table('location_media')->where('location_id', $location->id);
        $sort = (int) $q()->max('sort');
        $new = array_diff($ids, $q()->pluck('media_id')->all());
        foreach ($new as $id) {
            DB::table('location_media')->insert(['location_id' => $location->id, 'media_id' => $id, 'sort' => ++$sort]);
        }
        Audit::log('locatii.fotografii_adaugate', $location, ['media_ids' => array_values($new)], $location->id);
        PageService::flushPublicCache();

        return back()->with('status', $new ? 'Fotografii adăugate: '.count($new).'.' : 'Fotografiile erau deja asociate locației.');
    }

    public function updateLocationPhoto(Request $request, Location $location, int $row)
    {
        $this->guardLocation($request, $location, 'editeaza');
        $q = fn () => DB::table('location_media')->where('location_id', $location->id);
        abort_unless($q()->where('id', $row)->exists(), 404);
        $op = $request->validate(['op' => 'required|in:up,down,remove'])['op'];
        if ($op === 'remove') {
            $mediaId = $q()->where('id', $row)->value('media_id');
            $q()->where('id', $row)->delete();
            Audit::log('locatii.fotografie_eliminata', $location, ['media_id' => $mediaId], $location->id);
        } else {
            $this->move($q()->orderBy('sort')->orderBy('id')->pluck('id')->all(), $row, $op,
                fn (int $id, int $sort) => DB::table('location_media')->where('id', $id)->update(['sort' => $sort]));
        }
        PageService::flushPublicCache();

        return back()->with('status', $op === 'remove' ? 'Fotografia a fost scoasă de la această locație.' : 'Ordinea a fost schimbată.');
    }
}
