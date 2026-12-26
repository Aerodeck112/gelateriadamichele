<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\ContentImporter;
use App\Domain\Content\Services\PageService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use RuntimeException;
use ZipArchive;

/**
 * Importul pachetului de conținut produs de tools/capture/export-content.mjs.
 * Pachetele stau în storage/app/import/<nume>; importul nu șterge niciodată conținut existent și creează doar ciorne.
 */
class ImportController extends Controller
{
    private const BATCH = 15;
    private const MAX_UNPACKED = 2_000_000_000; // octeți, pentru arhivele încărcate din panou

    public function __construct(private ContentImporter $importer)
    {
    }

    public static function baseDir(): string
    {
        return rtrim((string) config('app.import_dir', storage_path('app/import')), '/');
    }

    /** Directorul unui pachet, numai dacă se află direct în directorul de import. */
    private function dir(string $name): string
    {
        abort_unless(preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]{0,99}$/', $name) === 1, 404);
        $base = realpath(self::baseDir());
        $real = realpath(self::baseDir().'/'.$name);
        abort_unless($base && $real && is_dir($real) && dirname($real) === $base && ! is_link(self::baseDir().'/'.$name), 404);

        return $real;
    }

    private function packages(): array
    {
        $out = [];
        foreach (glob(self::baseDir().'/*', GLOB_ONLYDIR) ?: [] as $d) {
            $name = basename($d);
            if (is_link($d) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]{0,99}$/', $name)) {
                continue;
            }
            $out[$name] = ['name' => $name, 'valid' => is_file("$d/content.json") && is_file("$d/checksums.json"),
                'modified' => @filemtime("$d/content.json") ?: filemtime($d), 'state' => $this->state($d)];
        }
        uasort($out, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return $out;
    }

    private function state(string $dir): ?array
    {
        $f = "$dir/import-state.json";

        return is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    }

    public function index(Request $request)
    {
        $packages = $this->packages();
        $name = (string) $request->query('pachet', '');
        $selected = $name !== '' && isset($packages[$name]) ? $packages[$name] : null;
        $summary = null;
        $problem = null;
        $reconciliation = null;
        if ($selected) {
            try {
                $info = $this->importer->inspect($this->dir($name));
                $summary = $this->summary($info);
                if (! empty($selected['state']['done'])) {
                    $reconciliation = $this->reconcile($info['content']);
                }
            } catch (RuntimeException $e) {
                $problem = $e->getMessage();
            }
        }

        return view('admin.import.index', ['packages' => $packages, 'selected' => $selected, 'summary' => $summary, 'problem' => $problem,
            'simulation' => $request->session()->get('simulation'), 'reconciliation' => $reconciliation, 'baseDir' => self::baseDir()]);
    }

    private function summary(array $info): array
    {
        $c = $info['content'];
        $ids = array_flip(array_column($c['media'] ?? [], 'id'));
        $orphans = [];
        foreach ($c['pages'] ?? [] as $p) {
            foreach ($p['blocks'] ?? [] as $b) {
                if (($b['type'] ?? '') === 'image' && ! isset($ids[$b['mediaId'] ?? ''])) {
                    $orphans[] = ($p['path'] ?? '?').' → '.substr((string) ($b['mediaId'] ?? 'fără identificator'), 0, 16);
                }
            }
        }

        return ['pages' => count($c['pages'] ?? []), 'media' => count($c['media'] ?? []), 'generated' => $c['generatedAt'] ?? null, 'source' => $c['source']['starts'][0] ?? null,
            'platform' => $c['source']['platform'] ?? null, 'integrity_errors' => $info['integrity_errors'], 'orphans' => $orphans];
    }

    /** Raport de reconciliere: ce conține pachetul față de ce există acum în baza de date. */
    private function reconcile(array $content): array
    {
        $shas = array_column($content['media'] ?? [], 'sha256');
        $present = $shas ? Media::whereIn('sha256', $shas)->pluck('sha256')->all() : [];
        $rows = [];
        foreach ($content['pages'] ?? [] as $p) {
            $path = '/'.trim(parse_url($p['path'], PHP_URL_PATH) ?: '/', '/');
            $page = Page::where('source_ref', $p['id'])->first() ?? Page::where('path', $path)->first();
            $rows[] = ['path' => $path, 'page' => $page, 'state' => ! $page ? 'lipsește' : ($page->published_version_id ? 'publicată' : 'ciornă'), 'local' => (bool) $page?->locally_edited];
        }

        return ['media_total' => count($shas), 'media_present' => count($present), 'media_missing' => array_values(array_diff($shas, $present)), 'pages' => $rows];
    }

    /** Încărcarea unui pachet ca arhivă ZIP. Se extrag numai content.json, checksums.json și fișierele din media/. */
    public function upload(Request $request)
    {
        $request->validate(['archive' => 'required|file|max:512000'], ['archive.*' => 'Alegeți o arhivă ZIP (sau copiați pachetul prin FTP dacă este prea mare pentru încărcare).']);
        $zip = new ZipArchive;
        if ($zip->open($request->file('archive')->getRealPath()) !== true) {
            return back()->withErrors(['archive' => 'Fișierul nu este o arhivă ZIP validă.']);
        }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        // Arhivele făcute din managerul de fișiere au de obicei un singur dosar la rădăcină: îl ignorăm.
        $prefix = '';
        $first = explode('/', $names[0] ?? '')[0].'/';
        if (! in_array('content.json', $names, true) && $first !== '/' && ! array_filter($names, fn ($n) => ! str_starts_with($n, $first))) {
            $prefix = $first;
        }
        if (! in_array($prefix.'content.json', $names, true) || ! in_array($prefix.'checksums.json', $names, true)) {
            $zip->close();

            return back()->withErrors(['archive' => 'Arhiva nu conține content.json și checksums.json. Încărcați pachetul produs de tools/capture/export-content.mjs.']);
        }
        $name = now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        $target = self::baseDir().'/'.$name;
        if (! is_dir("$target/media") && ! mkdir("$target/media", 0775, true)) {
            return back()->withErrors(['archive' => 'Directorul de import nu poate fi creat pe server.']);
        }
        $total = 0;
        $skipped = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $rel = substr($stat['name'], strlen($prefix));
            if ($rel === '' || str_ends_with($rel, '/')) {
                continue;
            }
            // Fără căi în afara pachetului, fără alte tipuri de fișiere.
            if (! str_starts_with($stat['name'], $prefix) || ! preg_match('#^(content\.json|checksums\.json|media/[A-Za-z0-9][A-Za-z0-9._\-]*)$#', $rel)) {
                $skipped++;
                continue;
            }
            $total += $stat['size'];
            $in = $total <= self::MAX_UNPACKED ? $zip->getStream($stat['name']) : false;
            if (! $in) {
                $zip->close();

                return back()->withErrors(['archive' => 'Arhiva este prea mare sau nu poate fi citită. Copiați pachetul prin FTP în '.self::baseDir().'.']);
            }
            $out = fopen("$target/$rel", 'wb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
        }
        $zip->close();
        Audit::log('import.pachet_incarcat', null, ['pachet' => $name, 'ignorate' => $skipped]);

        return redirect()->route('admin.import.index', ['pachet' => $name])
            ->with('status', 'Pachetul a fost încărcat.'.($skipped ? " Fișiere ignorate (nu fac parte din pachet): {$skipped}." : '').' Rulați mai întâi simularea.');
    }

    /** Simulare: verifică integritatea și numără ce s-ar întâmpla, fără nicio scriere în baza de date sau în biblioteca media. */
    public function simulate(Request $request, string $package)
    {
        $dir = $this->dir($package);
        try {
            $info = $this->importer->inspect($dir);
            $result = ['package' => $package, 'summary' => $this->summary($info), 'report' => null];
            if (! $info['integrity_errors']) {
                @unlink("$dir/import-state-simulare.json");
                $result['report'] = $this->importer->runBatch($dir, true, null, PHP_INT_MAX)['state']['report'];
                @unlink("$dir/import-state-simulare.json");
            }
        } catch (RuntimeException $e) {
            return redirect()->route('admin.import.index', ['pachet' => $package])->withErrors(['_' => $e->getMessage()]);
        }

        return redirect()->to(route('admin.import.index', ['pachet' => $package]).'#simulare')->with('simulation', $result);
    }

    /** Un lot de import real. Se apelează repetat până când „done” este adevărat; poate fi reluat oricând. */
    public function run(Request $request, string $package)
    {
        $dir = $this->dir($package);
        $started = ! is_file("$dir/import-state.json");
        try {
            $r = $this->importer->runBatch($dir, false, $request->user()->id, self::BATCH);
        } catch (RuntimeException $e) {
            return $request->expectsJson() ? response()->json(['error' => $e->getMessage()], 422)
                : redirect()->route('admin.import.index', ['pachet' => $package])->withErrors(['_' => $e->getMessage()]);
        }
        $s = $r['state'];
        if ($started) {
            Audit::log('import.pornit', null, ['pachet' => $package, 'total' => $s['totals']]);
        }
        if ($r['done']) {
            Audit::log('import.incheiat', null, ['pachet' => $package, 'raport' => $s['report']]);
            PageService::flushPublicCache();
        }
        if ($request->expectsJson()) {
            return response()->json(['done' => $r['done'], 'media_done' => $s['media_done'], 'pages_done' => $s['pages_done'], 'totals' => $s['totals']]);
        }

        return redirect()->to(route('admin.import.index', ['pachet' => $package]).'#import')
            ->with('status', $r['done'] ? 'Importul s-a încheiat. Verificați raportul de reconciliere.' : 'Lot importat. Continuați până la final.');
    }

    /** Șterge doar starea importului (nu și conținutul importat), ca pachetul să poată fi parcurs din nou de la început. */
    public function reset(string $package)
    {
        $this->importer->reset($this->dir($package));
        Audit::log('import.stare_resetata', null, ['pachet' => $package]);

        return redirect()->route('admin.import.index', ['pachet' => $package])->with('status', 'Starea importului a fost resetată. Conținutul deja importat nu a fost șters.');
    }
}
