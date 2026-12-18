<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $data['title'] }}</title>
<style>
@page { margin: 26px 30px 40px; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1b2a3a; }
.hd { border-bottom: 3px solid #062c55; padding-bottom: 6px; margin-bottom: 10px; }
.hd h1 { font-size: 18px; margin: 0; color: #062c55; }
.meta td { font-size: 9px; color: #445; padding: 1px 8px 1px 0; }
h2 { font-size: 12px; color: #1d5fbf; margin: 14px 0 4px; }
table.d { width: 100%; border-collapse: collapse; }
table.d th { background: #062c55; color: #fff; text-align: left; padding: 4px; font-size: 9px; }
table.d td { border-bottom: 1px solid #dde3ec; padding: 3px 4px; }
table.d tr:nth-child(even) td { background: #f5f7fb; }
.note { margin-top: 8px; padding: 6px 8px; background: #fff8e1; border-left: 3px solid #c9a227; font-size: 9px; }
.ft { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 8px; color: #778; }
</style></head>
<body>
<div class="ft">Pluto Edukasi · {{ $snap->uuid }} · versi data {{ $version }} · dibuat untuk {{ $user->name }} · Dokumen ini dicatat di log audit.</div>
<div class="hd">
  <h1>{{ $data['title'] }}</h1>
  <table class="meta"><tr>
    <td>Periode: {{ $snap->period_from?->format('d-m-Y') ?? '-' }} s.d. {{ $snap->period_to?->format('d-m-Y') ?? '-' }}</td>
    <td>Dibuat: {{ now()->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB</td>
  </tr><tr><td colspan="2">Scope: {{ implode('; ', array_column($snap->scope ?? [], 'text')) }}</td></tr></table>
</div>
@foreach($data['sheets'] as $name => $rows)
  <h2>{{ $name }}</h2>
  <table class="d">
    @foreach($rows as $i => $row)
      <tr>@foreach($row as $cell)@if($i === 0)<th>{{ $cell }}</th>@else<td>{{ is_float($cell) ? number_format($cell, 2, ',', '.') : $cell }}</td>@endif @endforeach</tr>
    @endforeach
  </table>
@endforeach
@if(!empty($data['note']))<div class="note">{{ $data['note'] }}</div>@endif
</body></html>
