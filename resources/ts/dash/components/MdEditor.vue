<script setup lang="ts">
/** Penyunting Markdown sederhana dengan pratinjau dari server (hasil sama dengan situs). */
import { ref, nextTick } from 'vue';
import { post } from '@/api';
import MediaPicker from './MediaPicker.vue';
const model = defineModel<string | null>({ default: '' });
defineProps<{ rows?: number; placeholder?: string }>();
const ta = ref<HTMLTextAreaElement | null>(null);
const tab = ref<'tulis' | 'pratinjau'>('tulis'); const html = ref(''); const pick = ref(false);
function wrap(before: string, after = before, sample = 'teks') {
  const el = ta.value!; const v = model.value || ''; const s = el.selectionStart; const e = el.selectionEnd;
  const sel = v.slice(s, e) || sample;
  model.value = v.slice(0, s) + before + sel + after + v.slice(e);
  nextTick(() => { el.focus(); el.selectionStart = s + before.length; el.selectionEnd = s + before.length + sel.length; });
}
function line(prefix: string, sample = 'teks') {
  const el = ta.value!; const v = model.value || ''; const s = el.selectionStart; const e = el.selectionEnd;
  const start = v.lastIndexOf('\n', s - 1) + 1; const block = v.slice(start, e) || sample;
  const out = block.split('\n').map((l, i) => (prefix === '1. ' ? `${i + 1}. ` : prefix) + l).join('\n');
  model.value = v.slice(0, start) + out + v.slice(Math.max(e, start));
  nextTick(() => el.focus());
}
function insert(text: string) {
  const el = ta.value; const v = model.value || ''; const s = el ? el.selectionStart : v.length;
  model.value = v.slice(0, s) + text + v.slice(s);
  nextTick(() => el?.focus());
}
function link() { const url = window.prompt('Alamat tautan (https://… atau /halaman)'); if (url) wrap('[', `](${url})`, 'teks tautan'); }
function table() { insert('\n| Kolom 1 | Kolom 2 |\n|---|---|\n| isi | isi |\n'); }
function onPick(m: any) { pick.value = false; insert(`\n![${m.alt || ''}](${m.url})\n`); }
async function preview() { tab.value = 'pratinjau'; html.value = '<p class="muted">Memuat…</p>'; html.value = (await post('cms/preview', { body: model.value || '' })).html || '<p class="muted">Kosong.</p>'; }
</script>
<template>
  <div class="mde">
    <div class="mde-bar">
      <button type="button" :class="{ on: tab === 'tulis' }" @click="tab = 'tulis'">Tulis</button>
      <button type="button" :class="{ on: tab === 'pratinjau' }" @click="preview">Pratinjau</button>
      <span class="sep"></span>
      <template v-if="tab === 'tulis'">
        <button type="button" title="Tebal" @click="wrap('**')"><b>B</b></button>
        <button type="button" title="Miring" @click="wrap('_')"><i>I</i></button>
        <button type="button" title="Judul bagian" @click="line('## ', 'Judul bagian')">H2</button>
        <button type="button" title="Subjudul" @click="line('### ', 'Subjudul')">H3</button>
        <button type="button" title="Daftar" @click="line('- ')">• Daftar</button>
        <button type="button" title="Daftar bernomor" @click="line('1. ')">1. Daftar</button>
        <button type="button" title="Kutipan" @click="line('> ')">❝</button>
        <button type="button" title="Tautan" @click="link">🔗</button>
        <button type="button" title="Tabel" @click="table">▦</button>
        <button type="button" title="Gambar" @click="pick = true">🖼 Gambar</button>
      </template>
    </div>
    <textarea v-show="tab === 'tulis'" ref="ta" v-model="model" :rows="rows || 14" :placeholder="placeholder || 'Tulis dengan Markdown…'" class="mde-ta"></textarea>
    <div v-if="tab === 'pratinjau'" class="mde-prev prose-app" v-html="html"></div>
    <small class="hint">Markdown: **tebal**, _miring_, ## judul, - daftar, [teks](alamat). HTML mentah tidak diizinkan.</small>
    <MediaPicker v-if="pick" @pick="onPick" @close="pick = false" />
  </div>
</template>
