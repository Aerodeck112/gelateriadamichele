@extends('site.layout')
@section('content')
<article class="wrap narrow prose page">
  <h1>{{ $page['title'] }}</h1>
  @include('site.partials.sections', ['sections' => $page['sections'], 'stepLevel' => 2])
</article>
@endsection
