@extends('layouts.site')
@section('title', $area ? 'Laporan kegiatan '.$area->name : 'Laporan kegiatan workshop')
@section('description', 'Laporan pelaksanaan workshop guru Pluto Edukasi: ringkasan kegiatan, capaian, dan foto-foto kegiatan dari setiap angkatan.')
@section('content')
<section class="page-head">
  <div class="sec-in">
    <span class="eyebrow">Laporan kegiatan</span>
    <h1>{{ $area ? 'Workshop guru di '.$area->name : 'Dari ruang workshop guru Pluto' }}</h1>
    <p>Ringkasan pelaksanaan setiap angkatan workshop, angka capaian, dan foto-foto kegiatan.@if($total['laporan']) {{ $total['laporan'] }} laporan, {{ $total['foto'] }} foto.@endif</p>
    @if($areas->count() > 1)
    <div class="filter-chips">
      <a href="/kegiatan" class="{{ $area ? '' : 'on' }}">Semua wilayah</a>
      @foreach($areas as $a)<a href="/kegiatan?wilayah={{ $a->code }}" class="{{ $area?->id === $a->id ? 'on' : '' }}">{{ $a->name }}</a>@endforeach
    </div>
    @endif
  </div>
</section>
<section class="sec">
  <div class="sec-in">
    @if($posts->count())
      <div class="ngrid">@foreach($posts as $n)@include('site.partials.report-card', ['n' => $n])@endforeach</div>
      @if($posts->hasPages())
        <div class="pager2">
          @if($posts->previousPageUrl())<a href="{{ $posts->previousPageUrl() }}">← Sebelumnya</a>@endif
          <span>Halaman {{ $posts->currentPage() }} dari {{ $posts->lastPage() }}</span>
          @if($posts->nextPageUrl())<a href="{{ $posts->nextPageUrl() }}">Berikutnya →</a>@endif
        </div>
      @endif
    @else
      <p class="muted">Belum ada laporan kegiatan.</p>
    @endif
  </div>
</section>
@endsection
