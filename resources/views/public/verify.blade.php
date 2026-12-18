@extends('layouts.site')
@section('title', 'Verifikasi sertifikat')
@section('body_class', 'auth')
@section('content')
<main class="auth-wrap">
  <div class="auth-card">
    <h1>Verifikasi sertifikat</h1>
    @if ($c)
      @if ($c->revoked_at)
        <div class="notice err" style="font-size:17px">❌ <b>Sertifikat TIDAK BERLAKU</b> (dicabut {{ $c->revoked_at->timezone('Asia/Jakarta')->translatedFormat('j F Y') }}).</div>
      @else
        <div class="notice ok" style="font-size:17px">✅ <b>Sertifikat sah dan berlaku.</b></div>
      @endif
      <dl class="kvs">
        <dt>Nomor</dt><dd>{{ $c->serial }}</dd>
        <dt>Nama</dt><dd>{{ $c->snapshot['name'] }}</dd>
        <dt>Kegiatan</dt><dd>{{ $c->snapshot['workshop'] }}</dd>
        <dt>Program</dt><dd>{{ $c->snapshot['program'] }}</dd>
        <dt>Tanggal</dt><dd>{{ \Illuminate\Support\Carbon::parse($c->snapshot['start'])->translatedFormat('j F Y') }} – {{ \Illuminate\Support\Carbon::parse($c->snapshot['end'])->translatedFormat('j F Y') }}</dd>
        <dt>Beban belajar</dt><dd>{{ $c->snapshot['jp'] }} JP</dd>
        <dt>Diterbitkan</dt><dd>{{ $c->issued_at->timezone('Asia/Jakarta')->translatedFormat('j F Y') }}</dd>
      </dl>
      <p class="muted small">Halaman ini hanya menampilkan informasi minimum sertifikat. Kontak dan hasil tes peserta tidak ditampilkan.</p>
    @else
      @if ($notFound)<div class="notice err">Sertifikat tidak ditemukan. Periksa kembali nomor atau pindai ulang kode QR.</div>@endif
      <form method="get" action="/verifikasi" style="display:flex;flex-direction:column;gap:12px">
        <label>Nomor sertifikat<input name="serial" required placeholder="PE/…"></label>
        <button class="btn primary block">Periksa</button>
      </form>
    @endif
  </div>
</main>
@push('head')<style>.kvs{display:grid;grid-template-columns:130px 1fr;gap:6px 12px;margin:0}.kvs dt{color:#5F6F88}.kvs dd{margin:0;font-weight:600;color:var(--navy)}</style>@endpush
@endsection
