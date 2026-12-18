@php($wsum = $n->workshop ? \App\Services\WorkshopReport::summary($n->workshop) : null)
<a href="/berita/{{ $n->slug }}" class="ncard rcard">
  <div class="ncard-cv {{ $n->cover ? '' : 'ph' }}" @if($n->cover) style="background-image:url('{{ $n->cover->url }}')" @else style="--c:#0D5FAF" @endif>
    @unless($n->cover)<span>📸</span><b>Laporan kegiatan</b>@endunless
    @if($n->galleryCount())<i class="ph-count">📷 {{ $n->galleryCount() }} foto</i>@endif
  </div>
  <div class="ncard-in">
    <small class="tag">Laporan kegiatan</small>
    <b>{{ $n->title }}</b>
    @if($wsum)<small>🗓 {{ $wsum['dates'] }}@if($wsum['area'])<br>📍 {{ $wsum['area'] }}@endif</small>@endif
    <span>{{ \Illuminate\Support\Str::limit((string) $n->excerpt, 120) }}</span>
  </div>
</a>
