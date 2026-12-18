@extends('layouts.site')
@section('title', 'Check-in kehadiran')
@section('body_class', 'auth')
@section('content')
<main class="auth-wrap">
  <div class="auth-card">
    <h1>Check-in kehadiran</h1>
    <p class="muted">Masuk sebagai {{ auth()->user()->name }}.</p>
    @if ($result)
      <div class="notice ok" style="font-size:17px">{{ $result['status'] === 'tercatat' ? '✅ Kehadiran tercatat' : 'ℹ️ Kehadiran sudah tercatat sebelumnya' }}<br><b>{{ $result['session'] }}</b><br><span class="small">Waktu server: {{ \Illuminate\Support\Carbon::parse($result['checked_at'])->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB</span></div>
      <a href="/app" class="btn primary block">Ke Portal Guru</a>
    @elseif ($error)
      <div class="notice err">{{ $error }}</div>
      <a href="/app" class="btn primary block">Ke Portal Guru</a>
    @else
      <form method="post" action="/hadir">@csrf<input type="hidden" name="t" value="{{ $token }}"><button class="btn primary block">Catat kehadiran saya</button></form>
    @endif
  </div>
</main>
@endsection
