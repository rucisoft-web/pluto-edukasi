@extends('layouts.site')
@section('title', $p->seo_title ?: $p->name)
@section('description', $p->seo_description ?: \Illuminate\Support\Str::limit((string) ($p->summary ?: $p->tagline), 180))
@section('og_image', $p->hero?->url ?? '')
@section('content')
@if($draft)<div class="draft-bar">Pratinjau draf: halaman ini belum terlihat oleh pengunjung.</div>@endif
<section class="phero" style="--c:{{ $p->color }}">
  <div class="phero-in">
    <div>
      <a href="/produk" class="crumb">← Semua produk</a>
      <div class="phero-name"><span class="pico">{{ $p->icon }}</span>{{ $p->name }}</div>
      @if($p->tagline)<h1>{{ $p->tagline }}</h1>@endif
      @if($p->summary)<p>{{ $p->summary }}</p>@endif
      @if($p->audiences)<div class="chips">@foreach($p->audiences as $a)<span>{{ $a }}</span>@endforeach</div>@endif
      <div class="cta">
        @if($p->app_url)<a href="{{ $p->app_url }}" class="btn gold lg" rel="noopener">{{ $p->cta_label ?: 'Buka '.$p->name }}</a>@endif
        <a href="/kontak?produk={{ $p->slug }}" class="btn ghost lg">Tanya tentang {{ $p->name }}</a>
      </div>
    </div>
    @if($p->hero)<div class="phero-img"><img src="{{ $p->hero->url }}" alt="{{ $p->hero->alt ?: $p->name }}"></div>@endif
  </div>
</section>

@if($p->features)
<section class="sec">
  <div class="sec-in">
    <h2>Yang bisa dilakukan</h2>
    <div class="fgrid2">
      @foreach($p->features as $f)
        <div class="fcard" style="--c:{{ $p->color }}"><span>{{ $f['icon'] ?? '✓' }}</span><b>{{ $f['title'] }}</b>@if(!empty($f['text']))<small>{{ $f['text'] }}</small>@endif</div>
      @endforeach
    </div>
  </div>
</section>
@endif

@if($p->body)
<section class="sec alt">
  <div class="sec-in prose">{!! \App\Services\Cms::render($p->body) !!}</div>
</section>
@endif

@if($gallery->count())
<section class="sec">
  <div class="sec-in">
    <h2>Tampilan</h2>
    <div class="gal">
      @foreach($gallery as $g)<figure><a href="{{ $g->url }}" target="_blank"><img src="{{ $g->url }}" alt="{{ $g->alt }}" loading="lazy"></a>@if($g->alt)<figcaption>{{ $g->alt }}</figcaption>@endif</figure>@endforeach
    </div>
  </div>
</section>
@endif

@if($p->faqs)
<section class="sec {{ $gallery->count() ? 'alt' : '' }}">
  <div class="sec-in narrow">
    <h2>Pertanyaan umum</h2>
    <div class="faq">
      @foreach($p->faqs as $f)<details><summary>{{ $f['q'] }}</summary><div class="prose">{!! \App\Services\Cms::render($f['a']) !!}</div></details>@endforeach
    </div>
  </div>
</section>
@endif

@if($news->count())
<section class="sec">
  <div class="sec-in">
    <div class="sec-head"><h2>Berita {{ $p->name }}</h2><a href="/berita?produk={{ $p->slug }}" class="more">Semua →</a></div>
    <div class="ngrid">@foreach($news as $n)@include('site.partials.news-card', ['n' => $n])@endforeach</div>
  </div>
</section>
@endif

@if($others->count())
<section class="sec alt">
  <div class="sec-in">
    <h2>Produk lain di ekosistem</h2>
    <div class="mini-grid">
      @foreach($others as $o)<a href="/produk/{{ $o->slug }}" class="mini" style="--c:{{ $o->color }}"><span>{{ $o->icon }}</span><b>{{ $o->name }}</b><small>{{ $o->tagline }}</small></a>@endforeach
    </div>
  </div>
</section>
@endif
@endsection
