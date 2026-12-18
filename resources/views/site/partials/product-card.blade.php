<a href="/produk/{{ $p->slug }}" class="pcard" style="--c:{{ $p->color }}">
  <div class="pcard-top">
    @if($p->hero)<img src="{{ $p->hero->url }}" alt="{{ $p->hero->alt ?: $p->name }}" loading="lazy">@else<span class="pcard-ic">{{ $p->icon }}</span>@endif
    @if($p->kind === 'format')<em>Format konten</em>@endif
  </div>
  <div class="pcard-body">
    <b><span class="dot">{{ $p->icon }}</span>{{ $p->name }}</b>
    <span>{{ $p->tagline }}</span>
    <small>{{ \Illuminate\Support\Str::limit((string) $p->summary, 150) }}</small>
    <i>Selengkapnya →</i>
  </div>
</a>
