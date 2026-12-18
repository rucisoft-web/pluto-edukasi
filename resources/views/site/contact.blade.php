@extends('layouts.site')
@section('title', 'Hubungi kami')
@section('description', 'Hubungi tim Pluto Edukasi untuk demo produk, kerja sama sekolah, atau program pelatihan guru di daerah Anda.')
@section('content')
<section class="page-head"><div class="sec-in"><span class="eyebrow">Kontak</span><h1>Hubungi kami</h1><p>Untuk demo produk, kerja sama sekolah atau daerah, dan pertanyaan lain. Kami membalas lewat email pada hari kerja.</p></div></section>
<section class="sec">
  <div class="sec-in contact-grid">
    <div>
      @if(session('sent'))
        <div class="notice ok big">Terima kasih, pesan Anda sudah kami terima. Tim kami akan membalas ke email Anda.</div>
      @endif
      <form method="post" action="/kontak" class="cform">
        @csrf
        @if($errors->any())<div class="notice err">{{ $errors->first() }}</div>@endif
        <div class="two">
          <label>Nama <b>*</b><input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></label>
          <label>Email <b>*</b><input type="email" name="email" value="{{ old('email') }}" required maxlength="150" autocomplete="email"></label>
        </div>
        <div class="two">
          <label>Nomor telepon<input name="phone" value="{{ old('phone') }}" maxlength="30" autocomplete="tel"></label>
          <label>Sekolah / instansi<input name="institution" value="{{ old('institution') }}" maxlength="150" autocomplete="organization"></label>
        </div>
        <div class="two">
          <label>Saya adalah
            <select name="role">
              <option value="">Pilih</option>
              @foreach(['guru' => 'Guru', 'kepala_sekolah' => 'Kepala sekolah / yayasan', 'dinas' => 'Dinas pendidikan / pemerintah daerah', 'orang_tua' => 'Orang tua / siswa', 'mitra' => 'Calon mitra', 'lainnya' => 'Lainnya'] as $k => $v)
                <option value="{{ $k }}" @selected(old('role') === $k)>{{ $v }}</option>
              @endforeach
            </select>
          </label>
          <label>Produk yang ditanyakan
            <select name="product">
              <option value="">Umum / belum tahu</option>
              @foreach($products as $pp)<option value="{{ $pp->slug }}" @selected(old('product', $selected) === $pp->slug)>{{ $pp->name }}</option>@endforeach
            </select>
          </label>
        </div>
        <label>Pesan <b>*</b><textarea name="message" rows="6" required minlength="10" maxlength="3000">{{ old('message') }}</textarea></label>
        <label class="hp" aria-hidden="true">Situs web<input name="website" tabindex="-1" autocomplete="off"></label>
        <label class="check"><input type="checkbox" name="privacy" value="1" @checked(old('privacy'))> <span>Saya setuju data ini dipakai untuk menanggapi pesan saya dan tidak dibagikan ke pihak lain.</span></label>
        <button class="btn primary lg">Kirim pesan</button>
      </form>
    </div>
    <aside class="contact-side">
      <h3>Kontak langsung</h3>
      @if(!empty($site['contact_email']))<p>✉️ <a href="mailto:{{ $site['contact_email'] }}">{{ $site['contact_email'] }}</a></p>@endif
      @if(!empty($site['contact_phone']))<p>📞 {{ $site['contact_phone'] }}</p>@endif
      @if(!empty($site['whatsapp']))<p>💬 <a href="https://wa.me/{{ $site['whatsapp'] }}" target="_blank" rel="noopener">WhatsApp</a></p>@endif
      @if(!empty($site['address']))<p>📍 {{ $site['address'] }}</p>@endif
      <p class="muted small">{{ $site['company'] ?? '' }}</p>
      <hr>
      <h3>Sudah punya akun?</h3>
      <p class="small">Guru peserta workshop, tim sekolah, dan pejabat dapat masuk ke portal untuk bantuan langsung lewat menu tiket.</p>
      <a href="/masuk" class="btn teal">Masuk portal</a>
    </aside>
  </div>
</section>
@endsection
