<a href="/berita/{{ $n->slug }}" class="ncard">
  @if($n->cover)
    <div class="ncard-cv" style="background-image:url('{{ $n->cover->url }}')">@if($n->galleryCount())<i class="ph-count">📷 {{ $n->galleryCount() }} foto</i>@endif</div>
  @else
    <div class="ncard-cv ph" style="--c:{{ $n->product->color ?? '#0D5FAF' }}"><span>{{ $n->product->icon ?? '📰' }}</span><b>{{ $n->product->name ?? 'Pluto Edukasi' }}</b>@if($n->galleryCount())<i class="ph-count">📷 {{ $n->galleryCount() }} foto</i>@endif</div>
  @endif
  <div class="ncard-in">
    <small>{{ $n->published_at?->locale('id')->translatedFormat('j F Y') }}@if($n->workshop_id) · <em class="tag-in">Laporan kegiatan</em>@elseif($n->product) · <em style="color:{{ $n->product->color }}">{{ $n->product->name }}</em>@endif</small>
    <b>{{ $n->title }}</b>
    <span>{{ \Illuminate\Support\Str::limit((string) $n->excerpt, 140) }}</span>
  </div>
</a>
