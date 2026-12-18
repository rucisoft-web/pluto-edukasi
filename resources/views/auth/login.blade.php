@extends('layouts.site')
@section('title', 'Masuk')
@section('body_class', 'auth')
@section('content')
<main class="auth-wrap">
  <form method="post" action="/masuk" class="auth-card" id="login-form">
    @csrf
    <h1>Masuk ke Pluto Edukasi</h1>
    <p class="acro-sm">PLUTO · <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</p>
    <p class="muted">Untuk tim PT SEN, pejabat pemerintah daerah, guru peserta, dan Event Organizer mitra. Akun internal dan pemerintah wajib verifikasi dua langkah (MFA).</p>
    @if (session('status'))<div class="notice ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="notice err">{{ $errors->first() }}</div>@endif
    @if ($demo)
    <section class="demo-box" aria-label="Akun demo">
      <div class="demo-head"><b>Coba sebagai…</b><span>Pilih peran, lalu akun. Email dan kata sandi terisi otomatis.</span></div>
      <div class="demo-roles">
        @foreach ($demo['roles'] as $r)
          <button type="button" class="demo-role" data-role="{{ $r['key'] }}">{{ $r['label'] }} <small>{{ $r['count'] }}</small></button>
        @endforeach
      </div>
      <div class="demo-list" id="demo-list" hidden></div>
    </section>
    <div class="demo-sep"><span>atau masuk manual</span></div>
    @endif
    <label>Email<input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
    <label>Kata sandi<input type="password" name="password" id="login-pw" required autocomplete="current-password"></label>
    <button class="btn primary block">Masuk</button>
    <p class="muted small">Guru baru mendaftar lewat tautan/QR registrasi workshop. Lupa kata sandi? Hubungi tim dukungan PT SEN.</p>
  </form>
</main>
@if ($demo)
<script>
(function () {
  var data = @json($demo);
  var form = document.getElementById('login-form'), list = document.getElementById('demo-list');
  var email = form.querySelector('input[name=email]'), pw = document.getElementById('login-pw'), btn = form.querySelector('button.primary');
  function pick(a, el) {
    email.value = a.email; pw.value = data.password;
    list.querySelectorAll('.demo-acc').forEach(function (x) { x.classList.toggle('on', x === el); });
    btn.textContent = 'Masuk sebagai ' + a.name.split(',')[0];
  }
  form.querySelectorAll('.demo-role').forEach(function (b) {
    b.addEventListener('click', function () {
      form.querySelectorAll('.demo-role').forEach(function (x) { x.classList.toggle('on', x === b); });
      list.innerHTML = ''; list.hidden = false;
      data.accounts.filter(function (a) { return a.role === b.dataset.role; }).forEach(function (a, i) {
        var el = document.createElement('button'); el.type = 'button'; el.className = 'demo-acc';
        el.innerHTML = '<b></b><span></span><small></small>';
        el.children[0].textContent = a.name; el.children[1].textContent = a.note; el.children[2].textContent = a.email;
        el.addEventListener('click', function () { pick(a, el); });
        list.appendChild(el); if (i === 0) pick(a, el);
      });
    });
  });
})();
</script>
@endif
@endsection
