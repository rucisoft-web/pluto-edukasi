@php($s = $c->snapshot)
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Sertifikat {{ $c->serial }}</title>
<style>
@page { margin: 0; }
body { font-family: 'DejaVu Sans', sans-serif; margin: 0; color: #062c55; }
.frame { position: absolute; top: 18px; left: 18px; right: 18px; bottom: 18px; border: 6px solid #062c55; }
.inner { position: absolute; top: 30px; left: 30px; right: 30px; bottom: 30px; border: 2px solid #c9a227; padding: 28px 50px; text-align: center; }
.brand { font-size: 13px; letter-spacing: 4px; color: #1d5fbf; text-transform: uppercase; }
h1 { font-size: 38px; margin: 10px 0 4px; letter-spacing: 3px; }
.sub { font-size: 13px; color: #555; }
.name { font-size: 30px; font-weight: bold; margin: 26px 0 4px; border-bottom: 1px solid #c9a227; display: inline-block; padding: 0 40px 6px; }
.school { font-size: 14px; color: #333; }
.body { font-size: 14px; margin: 18px auto 0; width: 80%; line-height: 1.6; }
.foot { margin-top: 70px; width: 100%; }
.foot td { vertical-align: bottom; font-size: 11px; color: #444; }
.sign { border-top: 1px solid #062c55; padding-top: 4px; width: 220px; text-align: center; }
</style></head>
<body>
<div class="frame"></div>
<div class="inner">
  <div class="brand">Pluto Edukasi · PT SEN</div>
  <h1>SERTIFIKAT</h1>
  <div class="sub">Nomor: {{ $c->serial }}</div>
  <div class="sub" style="margin-top:18px">diberikan kepada</div>
  <div class="name">{{ $s['name'] ?? '-' }}</div>
  <div class="school">{{ $s['school'] ?? '' }}</div>
  <div class="body">
    telah menyelesaikan <b>{{ $s['workshop'] ?? '-' }}</b> ({{ $s['code'] ?? '' }})
    dalam program <b>{{ $s['program'] ?? '-' }}</b>
    pada {{ \Carbon\Carbon::parse($s['start'])->locale('id')->translatedFormat('j F Y') }}
    s.d. {{ \Carbon\Carbon::parse($s['end'])->locale('id')->translatedFormat('j F Y') }}
    @if(!empty($s['jp']))dengan beban {{ $s['jp'] }} JP @endif
    dan dinyatakan memenuhi kebijakan kelulusan workshop.
  </div>
  <table class="foot" width="100%"><tr>
    <td width="33%"><img src="{{ \App\Support\Qr::png($url, 4) }}" width="96" height="96"><br>Verifikasi: {{ $url }}</td>
    <td width="34%" align="center">Diterbitkan {{ $c->issued_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y') }}</td>
    <td width="33%" align="right"><div class="sign" style="margin-left:auto">Penyelenggara Program<br>PT SEN</div></td>
  </tr></table>
</div>
</body></html>
