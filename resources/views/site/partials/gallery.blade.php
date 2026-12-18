{{-- Galeri foto berketerangan dengan penampil layar penuh. $items: koleksi dari CmsPost::galleryItems() --}}
<div class="pgal" data-gallery>
  @foreach($items as $i => $g)
    <figure class="{{ $i === 0 && $items->count() >= 5 && $g['id'] !== ($coverId ?? null) ? 'wide' : '' }}">
      <a href="{{ $g['url'] }}" data-i="{{ $i }}" data-caption="{{ $g['caption'] }}"><img src="{{ $g['url'] }}" alt="{{ $g['alt'] ?: ($g['caption'] ?: $title) }}" loading="lazy" @if($g['width']) width="{{ $g['width'] }}" height="{{ $g['height'] }}" @endif></a>
      @if($g['caption'])<figcaption>{{ $g['caption'] }}</figcaption>@endif
    </figure>
  @endforeach
</div>
@once
@push('scripts')
<dialog class="lbox" id="lbox" aria-label="Foto kegiatan">
  <button class="lb-x" type="button" aria-label="Tutup">✕</button>
  <button class="lb-nav prev" type="button" aria-label="Sebelumnya">‹</button>
  <figure><img alt=""><figcaption><span class="lb-cap"></span><small class="lb-n"></small></figcaption></figure>
  <button class="lb-nav next" type="button" aria-label="Berikutnya">›</button>
</dialog>
<script>
(() => {
  const dlg = document.getElementById('lbox'); if (!dlg || !dlg.showModal) return;
  const img = dlg.querySelector('img'), cap = dlg.querySelector('.lb-cap'), num = dlg.querySelector('.lb-n');
  let list = [], cur = 0, x0 = null;
  const show = (i) => { cur = (i + list.length) % list.length; const a = list[cur]; img.src = a.href; img.alt = a.querySelector('img').alt; cap.textContent = a.dataset.caption || ''; num.textContent = (cur + 1) + ' / ' + list.length; };
  document.querySelectorAll('[data-gallery]').forEach((g) => g.addEventListener('click', (e) => {
    const a = e.target.closest('a[data-i]'); if (!a) return; e.preventDefault();
    list = Array.from(g.querySelectorAll('a[data-i]')); show(+a.dataset.i); dlg.showModal();
  }));
  dlg.querySelector('.prev').onclick = () => show(cur - 1);
  dlg.querySelector('.next').onclick = () => show(cur + 1);
  dlg.querySelector('.lb-x').onclick = () => dlg.close();
  dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
  dlg.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') show(cur - 1); if (e.key === 'ArrowRight') show(cur + 1); });
  dlg.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
  dlg.addEventListener('touchend', (e) => { if (x0 === null) return; const dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 50) show(cur + (dx < 0 ? 1 : -1)); x0 = null; });
})();
</script>
@endpush
@endonce
