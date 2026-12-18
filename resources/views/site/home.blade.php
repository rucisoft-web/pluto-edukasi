@extends('layouts.site')
@section('title', 'Ekosistem pembelajaran digital untuk sekolah Indonesia')
@section('content')
<section class="hero">
  <div class="hero-in">
    <div>
      @if(!empty($site['hero_eyebrow']))<span class="eyebrow">{{ $site['hero_eyebrow'] }}</span>@endif
      <h1>{{ $site['hero_title'] }}</h1>
      <p class="acro"><b>PLUTO</b> = <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</p>
      @if(!empty($site['hero_text']))<p>{{ $site['hero_text'] }}</p>@endif
      <div class="cta">
        <a href="/produk" class="btn gold lg">Lihat produk</a>
        <a href="/kontak" class="btn ghost lg">Hubungi kami</a>
      </div>
    </div>
    <div class="hero-art">
      <div class="orbit">
        <div class="orbit-core"><img src="/pluto-icon.svg" alt="" width="64" height="64"><b>Pluto Edukasi</b></div>
        @foreach($products->take(6) as $i => $p)
          <a href="/produk/{{ $p->slug }}" class="orbit-item o{{ $i }}" style="--c:{{ $p->color }}"><span>{{ $p->icon }}</span>{{ $p->name }}</a>
        @endforeach
      </div>
    </div>
  </div>
</section>

<section class="sec" id="produk">
  <div class="sec-in">
    <span class="eyebrow dark">Produk</span>
    <h2>Satu ekosistem, setiap kebutuhan sekolah</h2>
    <p class="sec-lead">Setiap produk bisa dipakai sendiri, dan makin kuat bila dipakai bersama: akun, data sekolah, dan materi saling tersambung.</p>
    <div class="pgrid">
      @forelse($products as $p)
        @include('site.partials.product-card', ['p' => $p])
      @empty
        <p class="muted">Informasi produk segera hadir.</p>
      @endforelse
    </div>
  </div>
</section>

<section class="sec alt">
  <div class="sec-in">
    <span class="eyebrow dark">Alur konten</span>
    <h2>Materi .pluto mengalir dari guru ke kelas</h2>
    <p class="sec-lead">Satu berkas Pluto Media (.pluto) berisi halaman interaktif, tujuan pembelajaran, dan cakupan kelas. Berkas yang sama dipakai di semua produk.</p>
    <div class="flow2">
      <div><span>1</span><b>Susun</b><small>Guru menyusun materi interaktif di Pluto Studio, dibantu AI, lalu ditelaah.</small></div>
      <i>→</i>
      <div><span>2</span><b>Bagikan</b><small>Materi terbaik dibagikan atau dijual di Pluto Marketplace dengan lisensi yang jelas.</small></div>
      <i>→</i>
      <div><span>3</span><b>Ajarkan</b><small>Sekolah memakainya di Pluto Kelas dan layar interaktif (IFP), tetap jalan tanpa internet.</small></div>
      <i>→</i>
      <div><span>4</span><b>Pantau</b><small>Pemakaian tercatat sebagai data agregat untuk sekolah, program, dan dinas.</small></div>
    </div>
  </div>
</section>

<section class="sec" id="pemerintah">
  <div class="sec-in gov-band">
    <div>
      <span class="eyebrow dark">Pemerintah daerah & program</span>
      <h2>{{ $site['gov_title'] ?? 'Untuk dinas pendidikan dan pemerintah daerah' }}</h2>
      <p class="sec-lead">{{ $site['gov_text'] ?? '' }}</p>
      <ul class="ticks">
        <li>Workshop guru dengan presensi QR dan sertifikat yang bisa diverifikasi</li>
        <li>Peta sekolah dan pemanfaatan IFP per wilayah</li>
        <li>Akses pejabat sesuai kewenangan, dengan MFA dan jejak audit</li>
      </ul>
      <div class="cta"><a href="/masuk" class="btn primary lg">Masuk Government Portal</a><a href="/verifikasi" class="btn outline lg">Verifikasi sertifikat</a></div>
    </div>
    <div class="stat-band" style="grid-template-columns:1fr 1fr">
      <div><b>{{ number_format($stats['sekolah'], 0, ',', '.') }}</b><span>sekolah terdaftar</span></div>
      <div><b>{{ number_format($stats['workshop'], 0, ',', '.') }}</b><span>angkatan workshop</span></div>
      <div><b>{{ number_format($stats['guru'], 0, ',', '.') }}</b><span>guru peserta</span></div>
      <div><b>{{ number_format($stats['sertifikat'], 0, ',', '.') }}</b><span>sertifikat berlaku</span></div>
    </div>
  </div>
</section>

@if($reports->count())
<section class="sec">
  <div class="sec-in">
    <div class="sec-head"><div><span class="eyebrow dark">Laporan kegiatan</span><h2>Dari ruang workshop</h2></div><a href="/kegiatan" class="more">Semua laporan dan foto →</a></div>
    <div class="ngrid">
      @foreach($reports as $n)@include('site.partials.report-card', ['n' => $n])@endforeach
    </div>
  </div>
</section>
@endif

@if($news->count())
<section class="sec alt">
  <div class="sec-in">
    <div class="sec-head"><div><span class="eyebrow dark">Berita</span><h2>Kabar terbaru</h2></div><a href="/berita" class="more">Semua berita →</a></div>
    <div class="ngrid">
      @foreach($news as $n)@include('site.partials.news-card', ['n' => $n])@endforeach
    </div>
  </div>
</section>
@endif

<section class="cta-band">
  <h2>Ingin mencoba Pluto di sekolah atau daerah Anda?</h2>
  <p>Ceritakan kebutuhan Anda. Tim kami akan menghubungi untuk demo dan pendampingan.</p>
  <div class="cta"><a href="/kontak" class="btn gold lg">Hubungi kami</a>@if(!empty($site['whatsapp']))<a href="https://wa.me/{{ $site['whatsapp'] }}" class="btn ghost lg" rel="noopener" target="_blank">WhatsApp</a>@endif</div>
</section>
@endsection
