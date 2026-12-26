<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Content\Models\Flavor;
use App\Domain\Content\Models\Gallery;
use App\Domain\Content\Models\GalleryItem;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\PageVersion;
use App\Domain\Content\Models\Setting;
use App\Domain\Content\Services\MediaService;
use App\Domain\Content\Services\PageService;
use App\Domain\Locations\Models\Location;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Biblioteca media: încărcare validată după conținutul real, descrieri, punct focal, ștergere doar pentru fișiere nefolosite. */
class MediaController extends Controller
{
    /** Limita pe fișier, în KB. Serverul poate impune o limită mai mică (upload_max_filesize). */
    public const MAX_KB = 20480;

    private function listing(Request $request)
    {
        $q = Media::query()->orderByDesc('id');
        if (($term = trim((string) $request->query('q'))) !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('alt', 'like', $like)->orWhere('original_name', 'like', $like)->orWhere('caption', 'like', $like)->orWhere('id', (int) $term));
        }
        match ($request->query('tip')) {
            'imagini' => $q->where('mime', 'like', 'image/%'), 'video' => $q->where('mime', 'like', 'video/%'),
            'fara-alt' => $q->where('mime', 'like', 'image/%')->where(fn ($w) => $w->whereNull('alt')->orWhere('alt', '')->orWhere('needs_review', true)),
            default => null,
        };

        return $q;
    }

    public function index(Request $request)
    {
        return view('admin.media.index', ['items' => $this->listing($request)->paginate(48)->withQueryString(), 'maxKb' => $this->effectiveMaxKb()]);
    }

    /** Fragment HTML pentru selectorul de fișiere din editorul de pagini, galerii și setări. */
    public function picker(Request $request)
    {
        return view('admin.media.picker', ['items' => $this->listing($request)->paginate(24)->withQueryString()]);
    }

    private function effectiveMaxKb(): int
    {
        $toKb = function (string $v): int {
            $n = (int) $v;

            return match (strtolower(substr(trim($v), -1))) { 'g' => $n * 1048576, 'm' => $n * 1024, 'k' => $n, default => (int) ceil($n / 1024) };
        };
        $ini = $toKb((string) ini_get('upload_max_filesize'));

        return $ini > 0 ? min(self::MAX_KB, $ini) : self::MAX_KB;
    }

    public function store(Request $request, MediaService $media)
    {
        $request->validate(['files' => 'required|array|min:1|max:30', 'files.*' => 'required|file|max:'.self::MAX_KB], [
            'files.required' => 'Alegeți cel puțin un fișier.', 'files.*.max' => 'Fișierul depășește limita de '.(self::MAX_KB / 1024).' MB.',
            'files.*.file' => 'Încărcarea a eșuat (fișier prea mare pentru server sau transfer întrerupt).', 'files.*.uploaded' => 'Încărcarea a eșuat (fișier prea mare pentru server sau transfer întrerupt).',
        ]);
        $ok = [];
        $errors = [];
        foreach ($request->file('files') as $n => $file) {
            $name = mb_substr(basename((string) $file->getClientOriginalName()), 0, 200);
            try {
                // Tipul este stabilit de MediaService din conținut; extensia și antetul trimis de browser nu contează.
                $m = $media->store($file->getRealPath(), $name, ['needs_review' => true]);
                $ok[] = $m;
                if ($m->wasRecentlyCreated) {
                    Audit::log('media.incarcat', $m, ['original_name' => $name, 'mime' => $m->mime, 'bytes' => $m->bytes]);
                }
            } catch (\RuntimeException $e) {
                $errors["f$n"] = "{$name}: ".$e->getMessage();
            }
        }
        $new = count(array_filter($ok, fn ($m) => $m->wasRecentlyCreated));
        $status = $ok ? "Încărcate: {$new}".(count($ok) > $new ? ', deja existente: '.(count($ok) - $new) : '').'. Completați textul alternativ al imaginilor noi.' : null;
        $to = count($ok) === 1 && ! $errors ? redirect()->route('admin.media.edit', $ok[0]) : redirect()->route('admin.media.index');

        return $to->with('status', $status)->withErrors($errors);
    }

    public function edit(Request $request, Media $media)
    {
        return view('admin.media.edit', ['m' => $media, 'usage' => $this->usage($media), 'canEdit' => $request->user()->allows('media.editeaza')]);
    }

    public function update(Request $request, Media $media)
    {
        $data = $request->validate([
            'alt' => 'nullable|string|max:500', 'caption' => 'nullable|string|max:500', 'credit' => 'nullable|string|max:255',
            'focal_x' => 'required|numeric|between:0,1', 'focal_y' => 'required|numeric|between:0,1',
        ], [], ['focal_x' => 'punct focal orizontal', 'focal_y' => 'punct focal vertical', 'alt' => 'text alternativ', 'caption' => 'legendă', 'credit' => 'credit']);
        $media->fill($data + ['needs_review' => $media->isImage() && trim((string) ($data['alt'] ?? '')) === '' && ! $request->boolean('decorative')]);
        $changes = $media->getDirty();
        $media->save();
        if ($changes) {
            Audit::log('media.modificat', $media, $changes);
            PageService::flushPublicCache();
        }

        return redirect()->route('admin.media.edit', $media)->with('status', 'Salvat.');
    }

    public function destroy(Media $media)
    {
        if ($usage = $this->usage($media)) {
            return back()->withErrors(['_' => 'Fișierul este folosit și nu poate fi șters: '.implode('; ', array_column($usage, 0)).'.']);
        }
        $paths = array_merge([$media->path], array_column($media->variants ?? [], 'path'));
        DB::transaction(fn () => $media->delete());
        foreach ($paths as $p) {
            try {
                Storage::disk('media')->delete($p);
            } catch (\Throwable) {
                // fișier deja absent de pe disc: înregistrarea a fost oricum eliminată
            }
        }
        Audit::log('media.sters', $media, ['path' => $media->path, 'original_name' => $media->original_name, 'sha256' => $media->sha256]);
        PageService::flushPublicCache();

        return redirect()->route('admin.media.index')->with('status', 'Fișierul a fost șters.');
    }

    /**
     * Unde este folosit fișierul: [[descriere, adresă în panou sau null]].
     * La pagini se verifică versiunea publică, cele programate și ultima versiune; versiunile vechi din istoric nu blochează ștergerea.
     */
    public function usage(Media $media): array
    {
        $out = [];
        foreach (Flavor::where('media_id', $media->id)->get() as $f) {
            $out[] = ['aroma „'.$f->name.'”', route('admin.crud.edit', ['arome', $f->id])];
        }
        foreach (Gallery::whereIn('id', GalleryItem::where('media_id', $media->id)->select('gallery_id'))->get() as $g) {
            $out[] = ['galeria „'.$g->title.'”', route('admin.galleries.show', $g)];
        }
        foreach (Location::whereIn('id', DB::table('location_media')->where('media_id', $media->id)->select('location_id'))->get() as $l) {
            $out[] = ['locația „'.$l->name.'”', route('admin.locations.photos', $l)];
        }
        foreach (Setting::all() as $s) {
            $v = $s->value ?? [];
            $ids = array_merge([$v['media_id'] ?? null, $v['logo_media_id'] ?? null, $v['social_media_id'] ?? null], (array) ($v['story_media'] ?? []), (array) ($v['events_media'] ?? []));
            if (in_array($media->id, array_map('intval', array_filter($ids, 'is_scalar')), true)) {
                $out[] = ['setările site-ului ('.$s->key.')', route('admin.settings.index').'#'.$s->key];
            }
        }
        $latest = PageVersion::selectRaw('max(id) as id')->groupBy('page_id')->pluck('id');
        $versions = PageVersion::with('page')->where(fn ($w) => $w->whereIn('id', $latest)->orWhereIn('status', ['publicat', 'programat']))
            ->where(fn ($w) => $w->where('content', 'like', '%"media_id":'.$media->id.'%')->orWhere('content', 'like', '%'.$media->sha256.'%'))->get();
        foreach ($versions->groupBy('page_id') as $group) {
            foreach ($group as $v) {
                $hit = false;
                $content = $v->content;
                array_walk_recursive($content, function ($val, $key) use ($media, &$hit) {
                    $hit = $hit || ($key === 'media_id' && (int) $val === $media->id) || ($key === 'sha256' && $val === $media->sha256);
                });
                if ($hit) {
                    $out[] = ['pagina „'.$v->page->title.'” ('.$v->page->path.')', route('admin.pages.edit', $v->page_id)];
                    break;
                }
            }
        }

        return $out;
    }
}
