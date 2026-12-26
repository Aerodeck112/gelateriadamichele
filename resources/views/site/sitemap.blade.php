<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($urls as $i => $u)
<url><loc>{{ url($u[0]) }}</loc>@if (!empty($u[1]))<lastmod>{{ $u[1]->toDateString() }}</lastmod>@endif
@foreach (($u[2] ?? collect()) as $m)<image:image><image:loc>{{ \App\Domain\Content\Services\MediaService::url($m->path) }}</image:loc></image:image>
@endforeach
@if ($u[0] === '/galerie')@foreach ($images as $m)<image:image><image:loc>{{ \App\Domain\Content\Services\MediaService::url($m->path) }}</image:loc></image:image>
@endforeach @endif
</url>
@endforeach
</urlset>
