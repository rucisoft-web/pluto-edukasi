<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put, del } from '@/api';
import { can } from '../../session';
import { tgl } from '../../fmt';
import { act, useList } from '../../list';
import { confirmBox, toast } from '../../ui';
import Modal from '../../components/Modal.vue';
import Pager from '../../components/Pager.vue';
const L = useList('cms/media', { q: '', per_page: 48 });
const sel = ref<any>(null); const usage = ref<string[] | null>(null); const busy = ref(false);
async function open(m: any) { sel.value = { ...m }; usage.value = null; usage.value = (await get(`cms/media/${m.id}/usage`)).usage; }
async function onFiles(e: Event) {
  const files = Array.from((e.target as HTMLInputElement).files || []); busy.value = true;
  for (const f of files) { const fd = new FormData(); fd.append('file', f); await act(() => post('cms/media', fd)); }
  busy.value = false; (e.target as HTMLInputElement).value = ''; toast(files.length + ' gambar diunggah.'); L.load(1);
}
async function saveAlt() { if (await act(() => put('cms/media/' + sel.value.id, { alt: sel.value.alt }), 'Teks alternatif disimpan.')) { sel.value = null; L.load(); } }
async function remove() { if (await confirmBox('Hapus gambar', 'Gambar dihapus permanen dari server.', 'Hapus', true)) { if (await act(() => del('cms/media/' + sel.value.id), 'Gambar dihapus.')) { sel.value = null; L.load(); } } }
function copy(t: string) { navigator.clipboard?.writeText(t); toast('Disalin.'); }
const kb = (n: number) => (n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB');
onMounted(() => L.load());
</script>
<template>
  <div class="head"><div><RouterLink to="/cms" class="small">‹ Situs & CMS</RouterLink><h1>Pustaka gambar</h1><p class="muted">Gambar untuk halaman produk, berita, dan halaman informasi.</p></div>
    <label v-if="can('cms.edit')" class="btn primary">{{ busy ? 'Mengunggah…' : '⬆ Unggah gambar' }}<input type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif" hidden @change="onFiles" /></label></div>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari nama atau teks alternatif…" @input="L.search" /></div>
  <div v-if="!L.rows.value" class="muted">Memuat…</div>
  <div v-else class="mgrid big">
    <button v-for="m in L.rows.value" :key="m.id" class="mtile" @click="open(m)"><img :src="m.url" :alt="m.alt || ''" loading="lazy" /><span>{{ m.alt || m.original_name }}</span><small :class="{ 'bad-text': !m.alt }">{{ m.alt ? m.width + '×' + m.height : 'tanpa teks alternatif' }}</small></button>
  </div>
  <Pager :meta="L.meta.value" @go="L.load" />
  <Modal v-if="sel" :title="sel.original_name" wide @close="sel = null">
    <div class="grid2">
      <img :src="sel.url" :alt="sel.alt" style="width:100%;border-radius:10px;border:1px solid var(--line)" />
      <div>
        <dl class="dl"><dt>Ukuran</dt><dd>{{ sel.width }}×{{ sel.height }} px · {{ kb(sel.size) }}</dd><dt>Diunggah</dt><dd>{{ tgl(sel.created_at, true) }}</dd>
          <dt>Alamat</dt><dd><code>{{ sel.url }}</code> <button class="btn sm ghost" @click="copy(sel.url)">Salin</button></dd>
          <dt>Markdown</dt><dd><button class="btn sm ghost" @click="copy(`![${sel.alt || ''}](${sel.url})`)">Salin kode gambar</button></dd>
          <dt>Dipakai di</dt><dd><span v-if="usage === null" class="muted">memeriksa…</span><span v-else-if="!usage.length" class="muted">belum dipakai</span><span v-else>{{ usage.join(', ') }}</span></dd></dl>
        <label class="field"><span>Teks alternatif</span><input v-model="sel.alt" :disabled="!can('cms.edit')" placeholder="Jelaskan isi gambar untuk pembaca layar dan mesin pencari" /></label>
      </div>
    </div>
    <template #foot><button v-if="can('cms.edit') && usage && !usage.length" class="btn ghost danger" @click="remove">Hapus</button><span class="grow"></span><button class="btn" @click="sel = null">Tutup</button><button v-if="can('cms.edit')" class="btn primary" @click="saveAlt">Simpan</button></template>
  </Modal>
</template>
