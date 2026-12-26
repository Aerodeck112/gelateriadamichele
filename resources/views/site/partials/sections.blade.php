@foreach ($sections as $s)
  @switch($s['type'])
    @case('heading')<h{{ $s['level'] ?? 2 }}>{{ $s['text'] }}</h{{ $s['level'] ?? 2 }}>@break
    @case('text')@foreach (preg_split('/\n{2,}/', trim($s['text'] ?? '')) as $par)<p>{!! nl2br(e($par)) !!}</p>@endforeach @break
    @case('list')<{{ !empty($s['ordered']) ? 'ol' : 'ul' }}>@foreach ($s['items'] ?? [] as $it)<li>{{ $it }}</li>@endforeach</{{ !empty($s['ordered']) ? 'ol' : 'ul' }}>@break
    @case('button')@if (!empty($s['href']))<p><a class="btn" href="{{ $s['href'] }}">{{ $s['text'] }}</a></p>@endif @break
    @case('image')@if ($s['media'])<figure class="figure"><x-picture :media="$s['media']" :alt="$s['alt'] ?? null" sizes="(min-width: 900px) 820px, 100vw" />
      @if (!empty($s['caption']) || !empty($s['credit']))<figcaption>{{ $s['caption'] ?? '' }}@if (!empty($s['credit'])) <span class="credit">Foto: {{ $s['credit'] }}</span>@endif</figcaption>@endif</figure>@endif @break
    @case('faq')<section class="faq">@foreach ($s['items'] ?? [] as $q)<details><summary>{{ $q['q'] ?? '' }}</summary><p>{{ $q['a'] ?? '' }}</p></details>@endforeach</section>@break
    @case('steps')<ol class="steps">@foreach ($s['items'] ?? [] as $st)<li><div><h{{ $stepLevel ?? 3 }} class="step-title">{{ $st['title'] ?? '' }}</h{{ $stepLevel ?? 3 }}><p>{{ $st['text'] ?? '' }}</p></div>@if (!empty($st['media']))<x-picture :media="$st['media']" sizes="(min-width: 900px) 420px, 100vw" />@endif</li>@endforeach</ol>@break
    @case('video')@if ($s['media'])<figure class="figure"><video controls preload="none" playsinline @if (!empty($s['poster'])) poster="{{ $s['poster'] }}" @endif src="{{ \App\Domain\Content\Services\MediaService::url($s['media']->path) }}"></video>@if (!empty($s['caption']))<figcaption>{{ $s['caption'] }}</figcaption>@endif</figure>@endif @break
  @endswitch
@endforeach
