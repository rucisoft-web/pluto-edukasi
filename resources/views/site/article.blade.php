@extends('layouts.site')
@section('title', $p->seo_title ?: $p->title)
@section('description', $p->seo_description ?: \Illuminate\Support\Str::limit((string) $p->excerpt, 180))
@section('og_image', $p->cover?->url ?? ($gallery->first()['url'] ?? ''))
@section('og_type', 'article')
@section('content')
@if($draft)<div class="draft-bar">Pratinjau draf{{ $p->status === 'terbit' && $p->published_at ? ': dijadwalkan terbit '.$p->published_at->locale('id')->translatedFormat('j F Y H:i') : '' }}. Belum terlihat oleh pengunjung.</div>@endif
<article class="art {{ $ws ? 'art-report' : '' }}">
  <header class="art-head">
    @if($ws)
      <a href="/kegiatan" class="crumb dark">← Laporan kegiatan</a>
    @else
      <a href="/berita" class="crumb dark">← Berita</a>
    @endif
    <div class="art-meta">@if($ws)<span class="tag">Laporan kegiatan</span> · @endif{{ ($p->published_at ?? $p->created_at)->locale('id')->translatedFormat('l, j F Y') }}@if($p->product) · <a href="/produk/{{ $p->product->slug }}" style="color:{{ $p->product->color }}">{{ $p->product->name }}</a>@endif</div>
    <h1>{{ $p->title }}</h1>
    @if($p->excerpt)<p class="art-lead">{{ $p->excerpt }}</p>@endif
  </header>
  @if($ws)
    <aside class="ws-box">
      <dl>
        <div><dt>Kegiatan</dt><dd>{{ $ws['name'] }}</dd></div>
        <div><dt>Tanggal</dt><dd>{{ $ws['dates'] }}</dd></div>
        @if($ws['venue'])<div><dt>Tempat</dt><dd>{{ $ws['venue'] }}</dd></div>@endif
        @if($ws['area'])<div><dt>Wilayah</dt><dd>{{ $ws['area'] }}</dd></div>@endif
        @if($ws['program'])<div><dt>Program</dt><dd>{{ $ws['program'] }}</dd></div>@endif
        @if($ws['organizer'])<div><dt>Pelaksana</dt><dd>{{ $ws['organizer'] }}</dd></div>@endif
      </dl>
      @if($stats && $stats['peserta'])
        <div class="ws-stats">
          <div><b>{{ $stats['peserta'] }}</b><span>guru hadir</span></div>
          <div><b>{{ $stats['sekolah'] }}</b><span>sekolah</span></div>
          <div><b>{{ $stats['jp'] }}</b><span>jam pelajaran</span></div>
          @if($stats['sertifikat'])<div><b>{{ $stats['sertifikat'] }}</b><span>sertifikat terbit</span></div>@endif
          @if($stats['kepuasan'])<div><b>{{ str_replace('.', ',', (string) $stats['kepuasan']) }}<small>/5</small></b><span>kepuasan peserta</span></div>@endif
        </div>
      @endif
    </aside>
  @endif
  @if($p->cover)<figure class="art-cover"><img src="{{ $p->cover->url }}" alt="{{ $p->cover->alt ?: $p->title }}"></figure>@endif
  <div class="prose art-body">{!! \App\Services\Cms::render($p->body) !!}</div>
  @if($gallery->count())
    <section class="art-gal" id="galeri">
      <h2>{{ $ws ? 'Foto kegiatan' : 'Galeri foto' }} <small>{{ $gallery->count() }} foto</small></h2>
      @include('site.partials.gallery', ['items' => $gallery, 'title' => $p->title, 'coverId' => $p->cover_media_id])
    </section>
  @endif
</article>
@if($more->count())
<section class="sec alt">
  <div class="sec-in"><div class="sec-head"><h2>{{ $ws ? 'Laporan kegiatan lainnya' : 'Berita lainnya' }}</h2><a href="{{ $ws ? '/kegiatan' : '/berita' }}" class="more">Lihat semua →</a></div>
    <div class="ngrid">
      @foreach($more as $n)
        @include($ws ? 'site.partials.report-card' : 'site.partials.news-card', ['n' => $n])
      @endforeach
    </div></div>
</section>
@endif
@endsection
