<script setup lang="ts">
/** Pustaka gambar CMS: pilih gambar yang ada atau unggah baru. Dengan `multiple`, beberapa gambar dapat dipilih sekaligus. */
import { computed, onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { qs } from '../fmt';
import { act } from '../list';
import Modal from './Modal.vue';
const props = defineProps<{ multiple?: boolean; exclude?: number[] }>();
const emit = defineEmits<{ (e: 'pick', m: any): void; (e: 'pickMany', m: any[]): void; (e: 'close'): void }>();
const rows = ref<any[] | null>(null); const q = ref(''); const busy = ref(''); const alt = ref('');
const sel = ref<any[]>([]);
const skip = computed(() => new Set(props.exclude || []));
async function load() { rows.value = (await get('cms/media' + qs({ q: q.value, per_page: 60 }))).data; }
async function onFile(e: Event) {
  const files = Array.from((e.target as HTMLInputElement).files || []); if (!files.length) return;
  const done: any[] = [];
  for (const [i, f] of files.entries()) {
    busy.value = files.length > 1 ? `Mengunggah ${i + 1}/${files.length}…` : 'Mengunggah…';
    const fd = new FormData(); fd.append('file', f); fd.append('alt', alt.value);
    const m: any = await act(() => post('cms/media', fd));
    if (m) done.push(m);
  }
  busy.value = ''; (e.target as HTMLInputElement).value = '';
  if (!done.length) return;
  if (props.multiple) emit('pickMany', done); else emit('pick', done[0]);
}
function tap(m: any) {
  if (!props.multiple) { emit('pick', m); return; }
  const i = sel.value.findIndex((x) => x.id === m.id);
  if (i >= 0) sel.value.splice(i, 1); else sel.value.push(m);
}
const isSel = (m: any) => sel.value.some((x) => x.id === m.id);
let t: any; function search() { clearTimeout(t); t = setTimeout(load, 300); }
onMounted(load);
</script>
<template>
  <Modal :title="multiple ? 'Pilih foto' : 'Pilih gambar'" wide @close="emit('close')">
    <div class="toolbar">
      <input v-model="q" placeholder="Cari nama atau teks alternatif…" @input="search" />
      <span class="grow"></span>
      <input v-model="alt" placeholder="Teks alternatif gambar baru" style="min-width:240px" />
      <label class="btn primary sm" :class="{ disabled: busy }">{{ busy || (multiple ? '⬆ Unggah foto' : '⬆ Unggah gambar') }}<input type="file" :multiple="multiple" accept="image/jpeg,image/png,image/webp,image/gif" hidden @change="onFile" /></label>
    </div>
    <p class="small muted">JPG, PNG, WebP, atau GIF, maksimal 8 MB per berkas. Gambar lebar diperkecil otomatis dan data lokasi (EXIF) dibuang.<template v-if="multiple"> Klik beberapa gambar untuk memilih sekaligus.</template></p>
    <div v-if="!rows" class="muted">Memuat…</div>
    <div v-else class="mgrid">
      <button v-for="m in rows" :key="m.id" class="mtile" :class="{ on: isSel(m), used: skip.has(m.id) }" type="button" :disabled="skip.has(m.id)" @click="tap(m)" :title="m.alt || m.original_name">
        <img :src="m.url" :alt="m.alt || ''" loading="lazy" /><span>{{ skip.has(m.id) ? 'sudah di galeri' : m.alt || m.original_name }}</span>
        <i v-if="isSel(m)" class="mcheck">✓ {{ sel.findIndex((x) => x.id === m.id) + 1 }}</i>
      </button>
      <p v-if="!rows.length" class="muted">Belum ada gambar. Unggah gambar pertama.</p>
    </div>
    <template v-if="multiple" #foot><span class="small muted">{{ sel.length }} dipilih</span><span class="grow"></span><button class="btn" @click="emit('close')">Batal</button><button class="btn primary" :disabled="!sel.length" @click="emit('pickMany', sel)">Tambahkan ke galeri</button></template>
  </Modal>
</template>
