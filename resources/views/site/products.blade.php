@extends('layouts.site')
@section('title', 'Produk')
@section('description', 'Produk ekosistem Pluto Edukasi: Pluto Studio, Pluto Kelas, Pluto Marketplace, Pluto Bimbel, dan format konten .pluto.')
@section('content')
<section class="page-head">
  <div class="sec-in">
    <span class="eyebrow">Produk</span>
    <h1>Produk Pluto Edukasi</h1>
    <p>Pilih produk sesuai kebutuhan. Semuanya memakai akun, data sekolah, dan format materi yang sama.</p>
  </div>
</section>
<section class="sec">
  <div class="sec-in"><div class="pgrid">
    @forelse($products as $p)@include('site.partials.product-card', ['p' => $p])@empty<p class="muted">Informasi produk segera hadir.</p>@endforelse
  </div></div>
</section>
@endsection
