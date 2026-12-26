<article class="loc" data-location="{{ $l->id }}" @if ($l->coordinates_verified && $l->latitude) data-lat="{{ $l->latitude }}" data-lng="{{ $l->longitude }}" @endif>
  @if ($l->media->first())<a href="/locatii/{{ $l->slug }}" tabindex="-1" aria-hidden="true"><x-picture :media="$l->media->first()" :priority="$loop->first ?? false" sizes="(min-width: 900px) 380px, 100vw" /></a>@endif
  <div class="loc-body">
    <h2 class="loc-name"><a href="/locatii/{{ $l->slug }}">{{ $l->name }}</a></h2>
    @if ($l->address)<p class="loc-address">{{ $l->address }}, {{ $l->city }}</p>@endif
    <p class="open open-{{ $l->open['state'] }}">{{ $l->open['label'] }}</p>
    <p class="loc-distance" hidden></p>
    <p class="loc-actions">
      @if ($l->maps_url)<a class="btn btn-primary" href="{{ $l->maps_url }}" rel="noopener" data-track="traseu" data-track-label="{{ $l->slug }}">Deschide traseul</a>@endif
      <a class="btn" href="/locatii/{{ $l->slug }}" data-track="alege_locatie" data-track-label="{{ $l->slug }}">Detalii</a>
    </p>
  </div>
</article>
