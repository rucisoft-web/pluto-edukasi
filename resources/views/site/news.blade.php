@extends('layouts.site')
@section('title', $product ? 'Berita '.$product->name : 'Berita')
@section('description', 'Kabar terbaru dari ekosistem Pluto Edukasi: rilis produk, program pelatihan guru, dan cerita sekolah.')
@section('content')
<section class="page-head">
  <div class="sec-in">
    <span class="eyebrow">Berita</span>
    <h1>{{ $product ? 'Berita '.$product->name : 'Kabar terbaru Pluto Edukasi' }}</h1>
    <div class="filter-chips">
      <a href="/berita" class="{{ $product ? '' : 'on' }}">Semua</a>
      <a href="/kegiatan">📸 Laporan kegiatan</a>
      @foreach($products as $pp)<a href="/berita?produk={{ $pp->slug }}" class="{{ $product?->id === $pp->id ? 'on' : '' }}">{{ $pp->name }}</a>@endforeach
    </div>
  </div>
</section>
<section class="sec">
  <div class="sec-in">
    @if($posts->count())
      <div class="ngrid">@foreach($posts as $n)@include('site.partials.news-card', ['n' => $n])@endforeach</div>
      @if($posts->hasPages())
        <div class="pager2">
          @if($posts->previousPageUrl())<a href="{{ $posts->previousPageUrl() }}">← Sebelumnya</a>@endif
          <span>Halaman {{ $posts->currentPage() }} dari {{ $posts->lastPage() }}</span>
          @if($posts->nextPageUrl())<a href="{{ $posts->nextPageUrl() }}">Berikutnya →</a>@endif
        </div>
      @endif
    @else
      <p class="muted">Belum ada berita.</p>
    @endif
  </div>
</section>
@endsection
