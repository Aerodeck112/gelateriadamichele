@extends('site.layout')
@section('pagehero')<h1>{{ $page['title'] }}</h1>@endsection
@section('content')
<article class="wrap narrow prose page">
  @include('site.partials.sections', ['sections' => $page['sections'], 'stepLevel' => 2])
</article>
@endsection
