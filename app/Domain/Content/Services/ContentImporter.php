<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\Redirect;
use RuntimeException;

/**
 * Import repetabil al pachetului de conținut public (produs de tools/capture/export-content.mjs).
 * Rulează fără acces la vechiul domeniu. Identificare după sursă (source_ref), simulare, protecția editărilor locale,
 * verificare de integritate, protecție la căi nesigure, loturi reluabile și raport de reconciliere.
 */
class ContentImporter
{
    public function __construct(private MediaService $media, private PageService $pages)
    {
    }

    /** Verifică pachetul fără să scrie nimic. */
    public function inspect(string $dir): array
    {
        $dir = rtrim($dir, '/');
        foreach (['content.json', 'checksums.json'] as $f) {
            if (! is_file("$dir/$f")) {
                throw new RuntimeException("Lipsește {$f} din pachet.");
            }
        }
        $sums = json_decode(file_get_contents("$dir/checksums.json"), true)['files'] ?? null;
        $content = json_decode(file_get_contents("$dir/content.json"), true);
        if (! is_array($sums) || ! is_array($content) || ($content['schemaVersion'] ?? 0) !== 1) {
            throw new RuntimeException('Pachet invalid sau versiune de schemă necunoscută.');
        }
        $bad = [];
        foreach ($sums as $rel => $sha) {
            $path = $this->safePath($dir, $rel);
            if (! $path || ! is_file($path) || ! hash_equals($sha, hash_file('sha256', $path))) {
                $bad[] = $rel;
            }
        }
        foreach ($content['media'] ?? [] as $m) {
            if (! isset($sums[$m['file']])) {
                $bad[] = $m['file'].' (fără sumă de control)';
            }
        }

        return ['content' => $content, 'integrity_errors' => $bad];
    }

    /**
     * Un lot de import. Starea se ține în <dir>/import-state.json, deci importul poate fi întrerupt și reluat.
     *
     * @return array{done: bool, state: array}
     */
    public function runBatch(string $dir, bool $dryRun, ?int $userId = null, int $batch = 15): array
    {
        $dir = rtrim($dir, '/');
        $info = $this->inspect($dir);
        if ($info['integrity_errors']) {
            throw new RuntimeException('Pachetul nu a trecut verificarea de integritate: '.implode(', ', array_slice($info['integrity_errors'], 0, 5)));
        }
        $content = $info['content'];
        $stateFile = "$dir/import-state".($dryRun ? '-simulare' : '').'.json';
        $state = is_file($stateFile) ? json_decode(file_get_contents($stateFile), true) : null;
        $state ??= ['media_done' => 0, 'pages_done' => 0, 'report' => ['media' => ['importat' => 0, 'existent' => 0, 'refuzat' => []],
            'pagini' => ['create' => 0, 'actualizate' => 0, 'neschimbate' => 0, 'protejate_editare_locala' => []], 'redirectionari' => 0]];
        $r = &$state['report'];
        $budget = $batch;

        $mediaList = $content['media'] ?? [];
        while ($budget > 0 && $state['media_done'] < count($mediaList)) {
            $m = $mediaList[$state['media_done']++];
            $budget--;
            if (Media::where('sha256', $m['sha256'])->exists()) {
                $r['media']['existent']++;
                continue;
            }
            if ($dryRun) {
                $r['media']['importat']++;
                continue;
            }
            try {
                $this->media->store($this->safePath($dir, $m['file']), basename(parse_url($m['originalUrls'][0] ?? '', PHP_URL_PATH) ?: $m['file']), [
                    'alt' => $m['alt'] ?? null, 'caption' => $m['caption'] ?? null, 'credit' => $m['credit'] ?? null,
                    'source_url' => $m['originalUrls'][0] ?? null, 'source_ref' => $m['id'], 'needs_review' => empty($m['alt']),
                ]);
                $r['media']['importat']++;
            } catch (\Throwable $e) {
                $r['media']['refuzat'][] = $m['file'].': '.$e->getMessage();
            }
        }

        $pageList = $content['pages'] ?? [];
        while ($budget > 0 && $state['media_done'] >= count($mediaList) && $state['pages_done'] < count($pageList)) {
            $p = $pageList[$state['pages_done']++];
            $budget--;
            $path = '/'.trim(parse_url($p['path'], PHP_URL_PATH) ?: '/', '/');
            $snapshot = $this->snapshot($p);
            $page = Page::where('source_ref', $p['id'])->first() ?? Page::where('path', $path)->first();
            if ($page?->locally_edited) {
                $r['pagini']['protejate_editare_locala'][] = $path;
                continue;
            }
            $lastImport = $page?->versions()->where('origin', 'import')->orderByDesc('version')->first();
            if ($lastImport && $lastImport->content == $snapshot) {
                $r['pagini']['neschimbate']++;
                continue;
            }
            $page ? $r['pagini']['actualizate']++ : $r['pagini']['create']++;
            if (! $dryRun) {
                $page ??= Page::create(['path' => $path, 'title' => $snapshot['title'], 'source_ref' => $p['id']]);
                $page->update(['source_ref' => $p['id']]);
                // Importul creează întotdeauna o ciornă: publicarea rămâne o decizie editorială.
                $this->pages->saveDraft($page, $snapshot, $userId, 'import');
            }
            // Calea veche cu „/” final → aceeași cale fără, numai dacă diferă.
            $old = parse_url($p['path'], PHP_URL_PATH) ?: '/';
            if ($old !== $path && ! $dryRun) {
                Redirect::firstOrCreate(['from_path' => $old], ['to_path' => $path, 'code' => 301, 'source' => 'import']) ->wasRecentlyCreated && $r['redirectionari']++;
            }
        }

        $done = $state['media_done'] >= count($mediaList) && $state['pages_done'] >= count($pageList);
        $state['totals'] = ['media' => count($mediaList), 'pages' => count($pageList)];
        $state['done'] = $done;
        file_put_contents($stateFile.'.tmp', json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        rename($stateFile.'.tmp', $stateFile);

        return ['done' => $done, 'state' => $state];
    }

    public function reset(string $dir): void
    {
        foreach (['import-state.json', 'import-state-simulare.json'] as $f) {
            @unlink(rtrim($dir, '/').'/'.$f);
        }
    }

    private function snapshot(array $p): array
    {
        $sections = [];
        foreach ($p['blocks'] ?? [] as $b) {
            if (! in_array($b['region'] ?? 'main', ['main', null], true) || ! empty($b['hidden'])) {
                continue; // antetul, meniul și subsolul vechi nu devin conținut de pagină
            }
            $s = ['type' => $b['type'], 'source' => $b['id']];
            switch ($b['type']) {
                case 'heading': $s += ['level' => min(max((int) ($b['level'] ?? 2), 2), 4), 'text' => $b['text'] ?? ''];
                    if (($b['level'] ?? 2) == 1) {
                        continue 2; // H1 devine titlul paginii
                    }
                    break;
                case 'paragraph': $s['type'] = 'text'; $s['text'] = $b['text'] ?? ''; break;
                case 'list': $s += ['ordered' => ! empty($b['ordered']), 'items' => $b['items'] ?? []]; break;
                case 'button': $s += ['text' => $b['text'] ?? '', 'href' => $b['href'] ?? '']; break;
                case 'image':
                    $s += ['sha256' => $b['mediaId'] ?? null, 'alt' => $b['alt'] ?? null, 'caption' => $b['caption'] ?? null, 'credit' => $b['credit'] ?? null];
                    break;
                default: continue 2;
            }
            $sections[] = $s;
        }
        $h1 = collect($p['blocks'] ?? [])->first(fn ($b) => $b['type'] === 'heading' && ($b['level'] ?? 0) == 1);

        return [
            'title' => $h1['text'] ?? $p['title'] ?? 'Pagină', 'seo_title' => $p['title'] ?? null, 'seo_description' => $p['metaDescription'] ?? null,
            'sections' => $sections,
        ];
    }

    /** Refuză căile care ies din directorul pachetului (../, căi absolute, legături simbolice). */
    private function safePath(string $dir, string $rel): ?string
    {
        if ($rel === '' || str_contains($rel, "\0") || str_starts_with($rel, '/') || preg_match('#(^|/)\.\.(/|$)#', $rel) || str_contains($rel, '\\')) {
            return null;
        }
        $real = realpath("$dir/$rel");
        $base = realpath($dir);

        return $real && $base && str_starts_with($real, $base.DIRECTORY_SEPARATOR) && ! is_link("$dir/$rel") ? $real : null;
    }
}
