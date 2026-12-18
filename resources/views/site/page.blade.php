@extends('layouts.site')
@section('title', $p->seo_title ?: $p->title)
@section('description', $p->seo_description ?: \Illuminate\Support\Str::limit((string) $p->excerpt, 180))
@section('content')
@if($draft)<div class="draft-bar">Pratinjau draf: halaman ini belum terlihat oleh pengunjung.</div>@endif
<section class="page-head"><div class="sec-in"><h1>{{ $p->title }}</h1>@if($p->excerpt)<p>{{ $p->excerpt }}</p>@endif</div></section>
<section class="sec">
  <div class="sec-in narrow">
    @if($p->cover)<figure class="art-cover"><img src="{{ $p->cover->url }}" alt="{{ $p->cover->alt ?: $p->title }}"></figure>@endif
    <div class="prose">{!! \App\Services\Cms::render($p->body) !!}</div>
    <p class="muted small" style="margin-top:30px">Diperbarui {{ $p->updated_at->locale('id')->translatedFormat('j F Y') }}</p>
  </div>
</section>
@endsection
