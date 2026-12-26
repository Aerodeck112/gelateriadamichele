<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\PageVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Versiuni de pagină: fiecare salvare creează o versiune; publicarea mută indicatorul paginii. */
class PageService
{
    public function saveDraft(Page $page, array $content, ?int $userId, string $origin = 'editor'): PageVersion
    {
        return DB::transaction(function () use ($page, $content, $userId, $origin) {
            $last = (int) PageVersion::where('page_id', $page->id)->lockForUpdate()->max('version');
            if ($origin === 'editor') {
                $page->update(['locally_edited' => true]);
            }

            return $page->versions()->create(['version' => $last + 1, 'status' => 'ciorna', 'content' => $content, 'origin' => $origin, 'created_by' => $userId]);
        });
    }

    public function publish(PageVersion $version): void
    {
        DB::transaction(function () use ($version) {
            PageVersion::where('page_id', $version->page_id)->where('status', 'publicat')->update(['status' => 'arhivat']);
            $version->update(['status' => 'publicat', 'publish_at' => null]);
            $version->page->update(['published_version_id' => $version->id, 'title' => $version->content['title'] ?? $version->page->title]);
        });
        self::flushPublicCache();
    }

    /** Retrage pagina de pe site: versiunea publicată se arhivează, istoricul rămâne intact. */
    public function unpublish(Page $page): void
    {
        DB::transaction(function () use ($page) {
            PageVersion::where('page_id', $page->id)->where('status', 'publicat')->update(['status' => 'arhivat']);
            $page->update(['published_version_id' => null]);
        });
        self::flushPublicCache();
    }

    public function schedule(PageVersion $version, \DateTimeInterface $at): void
    {
        $version->update(['status' => 'programat', 'publish_at' => $at]);
    }

    public function publishDue(): int
    {
        $due = PageVersion::where('status', 'programat')->where('publish_at', '<=', now())->orderBy('publish_at')->get();
        $due->each(fn (PageVersion $v) => $this->publish($v));

        return $due->count();
    }

    /** Invalidarea cache-ului paginilor publice: se schimbă versiunea cheii. */
    public static function flushPublicCache(): void
    {
        Cache::forever('public_cache_version', (string) microtime(true));
    }

    public static function cacheVersion(): string
    {
        return (string) Cache::get('public_cache_version', '0');
    }
}
