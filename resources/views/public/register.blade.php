@extends('layouts.site')
@section('title', 'Registrasi '.$w->name)
@section('body_class', 'auth')
@section('content')
<main class="auth-wrap">
  <div class="auth-card reg-card">
    <span class="eyebrow dark">{{ $w->program->name }}</span>
    <h1>{{ $w->name }}</h1>
    <p class="muted">{{ $w->code }} · {{ $w->start_at->timezone($w->timezone)->translatedFormat('j F Y') }} – {{ $w->end_at->timezone($w->timezone)->translatedFormat('j F Y') }} · {{ $w->jp }} JP · {{ $w->venue_name ?? ucfirst($w->method) }}</p>
    @if (! $open)
      <div class="notice err">Registrasi untuk angkatan ini tidak dibuka. Hubungi panitia program untuk informasi angkatan lain.</div>
    @else
      @if ($full)
        <div class="notice warn">Kuota sudah penuh. Pendaftar baru masuk <b>daftar tunggu</b> dan dikabari bila ada kursi kosong.</div>
      @else
        <div class="notice ok">Sisa kuota: <b>{{ $left }}</b> dari {{ $w->capacity }}. Kursi dikonfirmasi setelah email terverifikasi dan sekolah terverifikasi.</div>
      @endif
      <form id="reg" novalidate>
        <div id="step1">
          <h3>1. Sekolah</h3>
          <label>Cari NPSN atau nama sekolah<input id="sq" autocomplete="off" placeholder="mis. 20212345 atau SD Negeri …"></label>
          <div id="sres" class="sres"></div>
          <div id="spick" class="notice ok" hidden></div>
          <label class="check"><input type="checkbox" id="snew"> Sekolah saya belum ada di daftar</label>
          <div id="snewbox" hidden>
            <label>Nama sekolah<input name="ns_name"></label>
            <label>NPSN (bila tahu)<input name="ns_npsn" maxlength="12"></label>
            <label>Jenjang<select name="ns_level">@foreach ($levels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label>Kecamatan<select name="ns_region">@foreach ($kecamatan as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach</select></label>
            <label>Alamat sekolah<input name="ns_address"></label>
            <p class="muted small">Petugas memeriksa sekolah sebelum pendaftaran dikonfirmasi. Sistem tidak membuat NPSN sementara.</p>
          </div>
          <h3>2. Data diri</h3>
          <label>Nama lengkap (dengan gelar)<input name="name" required autocomplete="name"></label>
          <div class="two">
            <label>Email<input name="email" type="email" required autocomplete="email"></label>
            <label>Nomor WhatsApp<input name="phone" required inputmode="tel" autocomplete="tel"></label>
          </div>
          <div class="two">
            <label>Jabatan<select name="position"><option>Guru kelas</option><option>Guru mata pelajaran</option><option>Guru BK</option><option>Kepala sekolah</option><option>Lainnya</option></select></label>
            <label>Kelas / mata pelajaran<input name="grade_subject" required placeholder="mis. Kelas 4 / Matematika"></label>
          </div>
          <details><summary class="small">NIP/NUPTK (hanya bila diminta panitia)</summary>
            <div class="two"><label>NIP<input name="nip" inputmode="numeric"></label><label>NUPTK<input name="nuptk" inputmode="numeric"></label></div>
          </details>
          <label>Kata sandi akun (min. 10 karakter; kosongkan bila sudah punya akun Pluto)<input name="password" type="password" autocomplete="new-password"></label>
          <label class="check"><input type="checkbox" name="privacy" value="1"> <span class="small">Saya menyetujui pemberitahuan privasi: data dipakai untuk penyelenggaraan workshop, layanan Pluto Edukasi, dan pelaporan agregat ke Dinas Pendidikan sesuai perjanjian berbagi data. Saya dapat meminta koreksi data.</span></label>
          <div id="err1" class="notice err" hidden></div>
          <button class="btn primary block" id="b1">Kirim kode verifikasi ke email</button>
        </div>
        <div id="step2" hidden>
          <h3>3. Verifikasi email</h3>
          <p class="muted">Masukkan 6 angka yang dikirim ke <b id="em"></b>. Kode berlaku 15 menit.</p>
          <div id="demo" class="notice ok" hidden></div>
          <label>Kode verifikasi<input id="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></label>
          <div id="err2" class="notice err" hidden></div>
          <button type="button" class="btn primary block" id="b2">Verifikasi & daftar</button>
        </div>
        <div id="done" hidden></div>
      </form>
    @endif
  </div>
</main>
@if ($open)
@push('scripts')
<script>
(function () {
  var csrf = document.querySelector('meta[name=csrf-token]').content, base = location.pathname, picked = null, f = document.getElementById('reg');
  function $(id) { return document.getElementById(id); }
  function call(url, method, body) {
    return fetch(url, { method: method, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = new Error(j.message || 'Gagal'); e.data = j; throw e; } return j; }); });
  }
  var t; $('sq').addEventListener('input', function () {
    clearTimeout(t); var q = this.value.trim(); if (q.length < 3) { $('sres').innerHTML = ''; return; }
    t = setTimeout(function () {
      fetch(base + '/sekolah?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
        $('sres').innerHTML = '';
        if (!j.data || !j.data.length) { $('sres').innerHTML = '<p class="muted small">Tidak ditemukan. Centang "Sekolah saya belum ada".</p>'; return; }
        j.data.forEach(function (s) {
          var b = document.createElement('button'); b.type = 'button'; b.className = 'demo-acc';
          b.innerHTML = '<b></b><span></span><small></small>'; b.children[0].textContent = s.name; b.children[1].textContent = (s.address || '-') + ' · Kec. ' + s.kecamatan; b.children[2].textContent = s.npsn;
          b.onclick = function () { picked = s; $('spick').hidden = false; $('spick').textContent = 'Dipilih: ' + s.name + ' (NPSN ' + s.npsn + ') — ' + (s.address || 'alamat belum tercatat') + '. Pastikan alamat sudah benar.'; $('sres').innerHTML = ''; $('snew').checked = false; $('snewbox').hidden = true; };
          $('sres').appendChild(b);
        });
      });
    }, 300);
  });
  $('snew').addEventListener('change', function () { $('snewbox').hidden = !this.checked; if (this.checked) { picked = null; $('spick').hidden = true; } });
  var email = '';
  f.addEventListener('submit', function (e) { e.preventDefault(); });
  $('b1').addEventListener('click', function (e) {
    e.preventDefault(); $('err1').hidden = true;
    var v = function (n) { var el = f.elements[n]; return el ? el.value.trim() : ''; };
    var body = { name: v('name'), email: v('email'), phone: v('phone'), position: v('position'), grade_subject: v('grade_subject'), nip: v('nip') || null, nuptk: v('nuptk') || null, password: v('password') || null, privacy: f.elements.privacy.checked };
    if (picked) body.npsn = picked.npsn; else if ($('snew').checked) body.new_school = { name: v('ns_name'), npsn: v('ns_npsn') || null, level: v('ns_level'), region_id: +v('ns_region'), address: v('ns_address') };
    else { $('err1').textContent = 'Pilih sekolah dari hasil pencarian atau centang "Sekolah saya belum ada".'; $('err1').hidden = false; return; }
    $('b1').disabled = true;
    call(base, 'POST', body).then(function (j) {
      email = body.email; $('em').textContent = email; $('step1').hidden = true; $('step2').hidden = false;
      if (j.demo_code) { $('demo').hidden = false; $('demo').textContent = 'Mode demo: email tidak dikirim. Kode Anda ' + j.demo_code; $('code').value = j.demo_code; }
    }).catch(function (er) { $('err1').textContent = er.message; $('err1').hidden = false; }).finally(function () { $('b1').disabled = false; });
  });
  $('b2').addEventListener('click', function () {
    $('err2').hidden = true; $('b2').disabled = true;
    call(base + '/verifikasi', 'POST', { email: email, code: $('code').value.trim() }).then(function (j) {
      $('step2').hidden = true; $('done').hidden = false;
      var msg = j.status === 'confirmed' ? '✅ Pendaftaran terkonfirmasi. Sampai jumpa di workshop!' : j.status === 'waitlisted' ? '⏳ Kuota penuh. Anda berada di daftar tunggu nomor ' + j.waitlist_no + '.' : '📝 Pendaftaran diterima dan menunggu verifikasi petugas (sekolah/identitas). Anda akan dikabari.';
      $('done').innerHTML = '<div class="notice ok" style="font-size:16px"></div><a class="btn primary block" href="/app">Buka Portal Guru</a>'; $('done').firstChild.textContent = msg;
    }).catch(function (er) {
      if (er.data && er.data.redirect) { $('step2').hidden = true; $('done').hidden = false; $('done').innerHTML = '<div class="notice err"></div><a class="btn primary block" href="/app">Buka Portal Guru</a>'; $('done').firstChild.textContent = er.message; return; }
      $('err2').textContent = er.message; $('err2').hidden = false;
    }).finally(function () { $('b2').disabled = false; });
  });
})();
</script>
@endpush
@endif
@push('head')<style>.reg-card{width:640px}.reg-card h3{margin:10px 0 0;color:var(--navy)}.sres{display:grid;gap:6px}.notice.warn{background:#FFF6DD;color:#6B4800}.reg-card select{min-height:48px;border:1px solid #C8D3E6;border-radius:12px;padding:10px 14px;font-size:16px;font-family:inherit}.reg-card details{font-size:14px}</style>@endpush
@endsection
