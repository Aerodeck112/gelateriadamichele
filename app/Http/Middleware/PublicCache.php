<?php

namespace App\Http\Middleware;

use App\Domain\Content\Services\PageService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Cache pentru paginile publice fără stare (fără sesiune, fără date private).
 * Invalidare la orice editare (versiunea cheii) și expirare la miezul nopții sau cel mult 10 minute,
 * astfel încât „Deschis acum” și disponibilitatea zilnică să nu rămână în urmă.
 */
class PublicCache
{
    public function handle(Request $request, Closure $next)
    {
        // Adresele vechi cu „/” final duc direct la echivalentul fără „/” (301), nu la pagina principală.
        $path = $request->getPathInfo();
        if ($request->isMethod('GET') && strlen($path) > 1 && str_ends_with($path, '/')) {
            $known = \App\Domain\Content\Models\Redirect::whereIn('from_path', [$path, rtrim($path, '/')])->exists();
            if (! $known) {
                $qs = $request->getQueryString();

                return redirect(rtrim($path, '/').($qs ? '?'.$qs : ''), 301);
            }
        }
        if (! $request->isMethod('GET') || $request->query() || app()->environment('testing') && ! config('app.public_cache_in_tests')) {
            return $next($request);
        }
        // Versiunea build-ului intră în cheie: după o actualizare, HTML-ul vechi (cu fișiere CSS/JS vechi) nu mai este servit.
        $build = @filemtime(public_path('build/manifest.json')) ?: 0;
        $key = 'page:'.PageService::cacheVersion().':'.$build.':'.sha1($request->getHost().$request->getPathInfo());
        if ($hit = Cache::get($key)) {
            return $this->compress($request, response($hit['body'], 200, $hit['headers'] + ['X-Cache' => 'HIT']));
        }
        $response = $next($request);
        if ($response->getStatusCode() === 200 && ! $response->headers->has('Set-Cookie')) {
            $ttl = min(600, max(30, now()->diffInSeconds(now()->addDay()->startOfDay(), true)));
            $headers = ['Content-Type' => $response->headers->get('Content-Type'), 'Cache-Control' => 'public, max-age=120'];
            Cache::put($key, ['body' => $response->getContent(), 'headers' => $headers], $ttl);
            $response->headers->set('Cache-Control', 'public, max-age=120');
            $response->headers->set('X-Cache', 'MISS');
        }

        return $this->compress($request, $response);
    }

    /**
     * Comprimă răspunsurile text atunci când serverul nu o face deja (găzduiri fără mod_deflate).
     * Un răspuns cu Content-Encoding este lăsat neatins de Apache, deci nu apare dublă comprimare.
     */
    private function compress(Request $request, $response)
    {
        $type = (string) $response->headers->get('Content-Type');
        if (! function_exists('gzencode') || ini_get('zlib.output_compression') || $response->headers->has('Content-Encoding')
            || ! str_contains((string) $request->headers->get('Accept-Encoding'), 'gzip') || ! preg_match('#^text/|xml#', $type)) {
            return $response;
        }
        $body = $response->getContent();
        if (! is_string($body) || strlen($body) < 1024) {
            return $response;
        }
        $response->setContent(gzencode($body, 6));
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Vary', 'Accept-Encoding');
        $response->headers->remove('Content-Length');

        return $response;
    }
}
