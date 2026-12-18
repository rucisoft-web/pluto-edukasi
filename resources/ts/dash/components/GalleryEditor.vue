<script setup lang="ts">
/**
 * Galeri foto berita/laporan: unggah banyak foto sekaligus (pilih berkas atau seret ke kotak),
 * ambil dari pustaka, beri keterangan per foto, ubah urutan, jadikan sampul.
 * v-model: [{ id, url, alt, caption }]
 */
import { ref } from 'vue';
import { post } from '@/api';
import { errMsg, toast } from '../ui';
import MediaPicker from './MediaPicker.vue';
const props = defineProps<{ modelValue: any[]; editable: boolean; coverId?: number | null; max?: number }>();
const emit = defineEmits<{ (e: 'update:modelValue', v: any[]): void; (e: 'cover', m: any): void }>();
const MAX = props.max ?? 60;
const busy = ref(''); const fails = ref<string[]>([]); const pick = ref(false); const over = ref(false);
const items = () => props.modelValue;
function set(v: any[]) { emit('update:modelValue', v); }
function add(ms: any[]) {
  const have = new Set(items().map((x) => x.id));
  const room = MAX - items().length;
  const fresh = ms.filter((m) => !have.has(m.id)).slice(0, Math.max(0, room)).map((m) => ({ id: m.id, url: m.url, alt: m.alt, caption: m.caption ?? '' }));
  if (ms.length > fresh.length && room <= ms.length) toast(`Galeri maksimal ${MAX} foto.`, 'err');
  set([...items(), ...fresh]);
}
async function uploadFiles(files: File[]) {
  files = files.filter((f) => /^image\/(jpeg|png|webp|gif)$/.test(f.type));
  if (!files.length) return;
  const room = MAX - items().length;
  if (files.length > room) { toast(`Galeri maksimal ${MAX} foto. ${files.length - room} berkas dilewati.`, 'err'); files = files.slice(0, room); }
  fails.value = [];
  const done: any[] = [];
  for (const [i, f] of files.entries()) {
    busy.value = `Mengunggah ${i + 1} dari ${files.length}…`;
    if (f.size > 8 * 1024 * 1024) { fails.value.push(`${f.name}: lebih dari 8 MB`); continue; }
    const fd = new FormData(); fd.append('file', f);
    try { done.push(await post('cms/media', fd)); } catch (e) { fails.value.push(`${f.name}: ${errMsg(e)}`); }
    if (done.length && (i % 4 === 3 || i === files.length - 1)) { add(done.splice(0)); }
  }
  if (done.length) add(done);
  busy.value = '';
  toast(fails.value.length ? `${files.length - fails.value.length} foto diunggah, ${fails.value.length} gagal.` : `${files.length} foto diunggah.`, fails.value.length ? 'err' : 'ok');
}
function onFiles(e: Event) { const t = e.target as HTMLInputElement; uploadFiles(Array.from(t.files || [])); t.value = ''; }
function onDrop(e: DragEvent) { over.value = false; if (!props.editable || busy.value) return; uploadFiles(Array.from(e.dataTransfer?.files || [])); }
function mv(i: number, d: number) { const a = [...items()]; const j = i + d; if (j < 0 || j >= a.length) return; [a[i], a[j]] = [a[j], a[i]]; set(a); }
function rm(i: number) { const a = [...items()]; a.splice(i, 1); set(a); }
function cap(i: number, v: string) { const a = [...items()]; a[i] = { ...a[i], caption: v }; set(a); }
</script>
<template>
  <div class="card gal-card" :class="{ over }" @dragover.prevent="editable && (over = true)" @dragleave.self="over = false" @drop.prevent="onDrop">
    <div class="row between wrap">
      <div><h3 style="margin:0">Galeri foto <span class="muted small">{{ modelValue.length }} / {{ MAX }}</span></h3>
        <p class="small muted" style="margin:4px 0 0">Foto tampil di bawah isi tulisan dan dapat diperbesar pengunjung. Seret foto ke kotak ini atau pilih beberapa berkas sekaligus.</p></div>
      <div v-if="editable" class="row">
        <button class="btn sm" type="button" :disabled="!!busy" @click="pick = true">🖼️ Dari pustaka</button>
        <label class="btn sm primary" :class="{ disabled: busy }">{{ busy || '⬆ Unggah foto' }}<input type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif" hidden :disabled="!!busy" @change="onFiles" /></label>
      </div>
    </div>
    <ul v-if="fails.length" class="small bad-text gap-top"><li v-for="f in fails" :key="f">{{ f }}</li></ul>
    <div v-if="!modelValue.length" class="gal-empty">{{ editable ? 'Belum ada foto. Seret foto kegiatan ke sini, atau klik Unggah foto (JPG/PNG/WebP, maks. 8 MB per foto).' : 'Belum ada foto.' }}</div>
    <div v-else class="gal-list">
      <div v-for="(g, i) in modelValue" :key="g.id" class="gal-item">
        <div class="gal-thumb"><img :src="g.url" :alt="g.alt || ''" loading="lazy" /><span class="gal-no">{{ i + 1 }}</span><span v-if="coverId === g.id" class="gal-cv">sampul</span></div>
        <div class="gal-meta">
          <textarea :value="g.caption" :disabled="!editable" rows="3" maxlength="300" placeholder="Keterangan foto, mis. Peserta praktik membuat kuis di Pluto Studio" @input="cap(i, ($event.target as HTMLTextAreaElement).value)"></textarea>
          <div v-if="editable" class="row wrap">
            <button class="btn sm ghost" type="button" :disabled="i === 0" title="Geser ke depan" @click="mv(i, -1)">◀</button>
            <button class="btn sm ghost" type="button" :disabled="i === modelValue.length - 1" title="Geser ke belakang" @click="mv(i, 1)">▶</button>
            <button v-if="coverId !== g.id" class="btn sm ghost" type="button" @click="emit('cover', g)">Jadikan sampul</button>
            <span class="grow"></span>
            <button class="btn sm ghost danger" type="button" title="Keluarkan dari galeri (gambar tetap di pustaka)" @click="rm(i)">✕</button>
          </div>
        </div>
      </div>
    </div>
    <MediaPicker v-if="pick" multiple :exclude="modelValue.map((g) => g.id)" @pick-many="add($event); pick = false" @close="pick = false" />
  </div>
</template>
