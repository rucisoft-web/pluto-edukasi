@extends('layouts.site')
@section('title', 'Verifikasi dua langkah')
@section('body_class', 'auth')
@section('content')
<main class="auth-wrap">
  <form method="post" action="{{ $setup ? '/mfa/atur' : '/mfa' }}" class="auth-card">
    @csrf
    <h1>{{ $setup ? 'Aktifkan verifikasi dua langkah' : 'Verifikasi dua langkah' }}</h1>
    <p class="muted">Akun {{ $user->isGov() ? 'pejabat pemerintah' : 'internal PT SEN' }} wajib memakai MFA. {{ $setup ? 'Pindai kode QR berikut dengan aplikasi autentikator (Google Authenticator, Microsoft Authenticator, Aegis), lalu masukkan 6 angka yang tampil.' : 'Buka aplikasi autentikator Anda lalu masukkan 6 angka untuk '.$user->email.'.' }}</p>
    @if ($errors->any())<div class="notice err">{{ $errors->first() }}</div>@endif
    @if ($setup)
      <div style="display:grid;place-items:center"><canvas id="qr" width="200" height="200" aria-label="Kode QR MFA"></canvas></div>
      <p class="muted small">Tidak bisa memindai? Masukkan kunci ini secara manual:<br><code style="word-break:break-all;font-size:15px">{{ $secret }}</code></p>
    @endif
    @if ($hint)
      <div class="notice ok">Mode demo: kode saat ini <b style="font-size:18px;letter-spacing:2px">{{ $hint }}</b> (hanya tampil untuk akun demo).</div>
    @endif
    <label>Kode 6 angka<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus value="{{ $hint }}"></label>
    <button class="btn primary block">{{ $setup ? 'Aktifkan & lanjutkan' : 'Verifikasi' }}</button>
    <p class="muted small"><a href="#" onclick="document.getElementById('lo').submit();return false">Keluar</a> · Kehilangan perangkat autentikator? Hubungi admin PT SEN untuk mengatur ulang MFA.</p>
  </form>
  <form id="lo" method="post" action="/keluar">@csrf</form>
</main>
@if ($setup)
@vite('resources/ts/qr.ts')
<script>window.addEventListener('load', function () { window.plutoQr && window.plutoQr(document.getElementById('qr'), @json($uri)); });</script>
@endif
@endsection
