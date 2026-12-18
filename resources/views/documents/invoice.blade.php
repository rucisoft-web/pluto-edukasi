@php($fmt = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'))
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Invoice {{ $inv->number ?? 'Draf' }}</title>
<style>
body { font-family: 'DejaVu Sans', Arial, sans-serif; color: #1b2a3a; margin: 32px; font-size: 13px; }
h1 { margin: 0; font-size: 24px; color: #062c55; }
.muted { color: #667; }
table.items { width: 100%; border-collapse: collapse; margin-top: 18px; }
table.items th { background: #062c55; color: #fff; text-align: left; padding: 7px; }
table.items td { border-bottom: 1px solid #dde; padding: 7px; }
.r { text-align: right; }
.tot td { padding: 4px 7px; }
.badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #e8eef8; color: #1d5fbf; font-size: 11px; }
.void { color: #b00020; font-weight: bold; font-size: 18px; }
@media print { .noprint { display: none; } }
</style></head>
<body>
<div class="noprint" style="margin-bottom:16px"><button onclick="window.print()">Cetak / simpan PDF</button></div>
<table width="100%"><tr>
  <td><h1>INVOICE</h1><div class="muted">{{ $inv->number ?? 'DRAF (belum diterbitkan)' }}</div>
    <div style="margin-top:6px"><span class="badge">{{ strtoupper($inv->status) }}</span></div>
    @if($inv->status === 'void')<div class="void">DIBATALKAN</div>@endif</td>
  <td align="right"><b>PT SEN</b><br><span class="muted">Pluto Edukasi</span></td>
</tr></table>
<table width="100%" style="margin-top:18px"><tr>
  <td valign="top"><div class="muted">Ditagihkan kepada</div><b>{{ $inv->payer_name }}</b>
    @if($inv->billing_address)<br>{{ $inv->billing_address }}@endif
    @if($inv->period_start)<br><span class="muted">Periode {{ $inv->period_start->format('d-m-Y') }} s.d. {{ $inv->period_end?->format('d-m-Y') }}</span>@endif</td>
  <td valign="top" align="right">
    <div>Tanggal: {{ optional($inv->issued_at)->timezone('Asia/Jakarta')?->format('d-m-Y') ?? '-' }}</div>
    <div>Jatuh tempo: {{ optional($inv->due_at)->format('d-m-Y') ?? '-' }}</div>
  </td>
</tr></table>
<table class="items">
  <tr><th>Uraian</th><th class="r">Qty</th><th class="r">Harga</th><th class="r">Jumlah</th></tr>
  @foreach($inv->items as $it)
  <tr><td>{{ $it->description }}</td><td class="r">{{ rtrim(rtrim((string) $it->quantity, '0'), '.') }}</td><td class="r">{{ $fmt($it->unit_price) }}</td><td class="r">{{ $fmt($it->amount) }}</td></tr>
  @endforeach
</table>
<table class="tot" align="right" style="margin-top:12px">
  <tr><td>Subtotal</td><td class="r">{{ $fmt($inv->subtotal) }}</td></tr>
  @if((float) $inv->discount > 0)<tr><td>Diskon</td><td class="r">-{{ $fmt($inv->discount) }}</td></tr>@endif
  <tr><td>Pajak</td><td class="r">{{ $fmt($inv->tax) }}</td></tr>
  <tr><td><b>Total</b></td><td class="r"><b>{{ $fmt($inv->total) }}</b></td></tr>
  <tr><td>Sudah dibayar</td><td class="r">{{ $fmt($inv->paid_amount) }}</td></tr>
  @if((float) $inv->credit_amount > 0)<tr><td>Nota kredit</td><td class="r">-{{ $fmt($inv->credit_amount) }}</td></tr>@endif
  <tr><td><b>Sisa tagihan</b></td><td class="r"><b>{{ $fmt($balance / 100) }}</b></td></tr>
</table>
<div style="clear:both;padding-top:30px" class="muted">Pembayaran melalui transfer ke rekening PT SEN dengan mencantumkan nomor invoice. Bukti transfer diunggah di Pluto Edukasi untuk diverifikasi tim keuangan.</div>
</body></html>
