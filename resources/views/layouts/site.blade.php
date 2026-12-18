@php
  $navProducts = \Illuminate\Support\Facades\Schema::hasTable('cms_products') ? \App\Models\CmsProduct::published()->orderBy('sort')->orderBy('id')->get(['slug', 'name', 'icon', 'color']) : collect();
  $navPages = \Illuminate\Support\Facades\Schema::hasTable('cms_posts') ? \App\Models\CmsPost::where('kind', 'halaman')->where('in_menu', true)->published()->orderBy('title')->get(['kind', 'slug', 'title']) : collect();
  $siteCfg = \App\Support\Settings::get('site');
  $metaDesc = trim($__env->yieldContent('description')) ?: 'Pluto Edukasi: ekosistem pembelajaran digital Pluto Studio, Pluto Kelas, Pluto Marketplace, dan Pluto Bimbel untuk guru, sekolah, dan pemerintah daerah.';
  $ogImage = trim($__env->yieldContent('og_image'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Ekosistem pembelajaran digital') · Pluto Edukasi</title>
  <meta name="description" content="{{ $metaDesc }}">
  <link rel="canonical" href="{{ url()->current() }}">
  <meta property="og:site_name" content="Pluto Edukasi">
  <meta property="og:title" content="@yield('title', 'Pluto Edukasi')">
  <meta property="og:description" content="{{ $metaDesc }}">
  <meta property="og:type" content="@yield('og_type', 'website')">
  <meta property="og:url" content="{{ url()->current() }}">
  @if($ogImage)<meta property="og:image" content="{{ url($ogImage) }}">@endif
  <meta name="theme-color" content="#0A3F7A">
  <link rel="icon" type="image/png" href="/favicon.png">
  @vite('resources/css/site.css')
  @stack('head')
</head>
<body class="@yield('body_class')">
  <header class="site-top">
    <a href="/" class="brand"><img src="/pluto-icon.svg" alt="" width="34" height="34"><span class="brand-txt">PLUTO EDUKASI<small>Perangkat LUnak Tutorial Online</small></span></a>
    <nav class="main-nav">
      <div class="nav-drop">
        <a href="/produk">Produk ▾</a>
        @if($navProducts->count())
          <div class="nav-menu">
            @foreach($navProducts as $np)
              <a href="/produk/{{ $np->slug }}"><span class="dot" style="background:{{ $np->color }}">{{ $np->icon }}</span>{{ $np->name }}</a>
            @endforeach
          </div>
        @endif
      </div>
      <a href="/berita">Berita</a>
      <a href="/kegiatan">Kegiatan</a>
      <a href="/#pemerintah">Untuk pemerintah</a>
      <a href="/verifikasi">Verifikasi sertifikat</a>
      <a href="/kontak">Kontak</a>
    </nav>
    <div class="spacer"></div>
    @auth
      <a href="{{ auth()->user()->isGov() ? '/pemerintah' : '/app' }}" class="btn teal">Buka portal</a>
    @else
      <a href="/masuk" class="btn teal">Masuk</a>
    @endauth
    <details class="burger">
      <summary aria-label="Menu">☰</summary>
      <div class="burger-menu">
        <a href="/produk"><b>Semua produk</b></a>
        @foreach($navProducts as $np)<a href="/produk/{{ $np->slug }}">{{ $np->icon }} {{ $np->name }}</a>@endforeach
        <a href="/berita">Berita</a>
        <a href="/kegiatan">Laporan kegiatan</a>
        <a href="/#pemerintah">Untuk pemerintah</a>
        <a href="/verifikasi">Verifikasi sertifikat</a>
        <a href="/kontak">Kontak</a>
      </div>
    </details>
  </header>
  @yield('content')
  <footer class="site-foot2">
    <div class="foot-in">
      <div class="foot-brand">
        <b>Pluto Edukasi</b>
        <span><b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</span>
        <span>{{ $siteCfg['company'] ?? 'PT Sarana E Commerce Nusantara' }}</span>
        @if(!empty($siteCfg['address']))<span>{{ $siteCfg['address'] }}</span>@endif
        @if(!empty($siteCfg['contact_email']))<a href="mailto:{{ $siteCfg['contact_email'] }}">{{ $siteCfg['contact_email'] }}</a>@endif
      </div>
      <div>
        <h4>Produk</h4>
        @foreach($navProducts as $np)<a href="/produk/{{ $np->slug }}">{{ $np->name }}</a>@endforeach
      </div>
      <div>
        <h4>Informasi</h4>
        <a href="/berita">Berita</a>
        <a href="/kegiatan">Laporan kegiatan</a>
        @foreach($navPages as $pg)<a href="/halaman/{{ $pg->slug }}">{{ $pg->title }}</a>@endforeach
        <a href="/kontak">Hubungi kami</a>
      </div>
      <div>
        <h4>Layanan</h4>
        <a href="/masuk">Masuk portal</a>
        <a href="/verifikasi">Verifikasi sertifikat</a>
        <a href="/#pemerintah">Government Portal</a>
      </div>
    </div>
    <div class="foot-bot">© {{ now()->year }} {{ $siteCfg['company'] ?? 'PT Sarana E Commerce Nusantara' }} · powered by <a href="https://rucisoft.id" rel="noopener">rucisoft.id</a></div>
  </footer>
  @stack('scripts')
</body>
</html>
