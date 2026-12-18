<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { can } from '../../session';
import { tgl, tone } from '../../fmt';
import { act } from '../../list';
const rows = ref<any[] | null>(null); const dirty = ref(false);
async function load() { rows.value = (await get('cms/products')).data; dirty.value = false; }
function move(i: number, d: number) { const a = rows.value!; const j = i + d; if (j < 0 || j >= a.length) return; [a[i], a[j]] = [a[j], a[i]]; dirty.value = true; }
async function saveOrder() { if (await act(() => post('cms/products/sort', { ids: rows.value!.map((r) => r.id) }), 'Urutan disimpan.')) load(); }
onMounted(load);
</script>
<template>
  <div class="head"><div><RouterLink to="/cms" class="small">‹ Situs & CMS</RouterLink><h1>Halaman produk</h1><p class="muted">Urutan di sini menjadi urutan di menu, beranda, dan halaman Produk.</p></div>
    <div class="row"><button v-if="dirty" class="btn" @click="saveOrder">Simpan urutan</button><RouterLink v-if="can('cms.edit')" to="/cms/produk/baru" class="btn primary">+ Produk</RouterLink></div></div>
  <div v-if="!rows" class="muted">Memuat…</div>
  <div v-else class="plist">
    <div v-for="(p, i) in rows" :key="p.id" class="prow" :style="{ '--c': p.color }">
      <div class="pthumb">
        <img v-if="p.hero" :src="p.hero" alt="" /><span v-else>{{ p.icon }}</span>
      </div>
      <div class="grow">
        <RouterLink :to="'/cms/produk/' + p.id" class="ptitle">{{ p.icon }} {{ p.name }}</RouterLink>
        <div class="small muted">{{ p.tagline }}</div>
        <div class="small muted">/produk/{{ p.slug }} · {{ p.posts }} berita · diubah {{ tgl(p.updated_at, true) }}{{ p.editor ? ' oleh ' + p.editor : '' }}</div>
      </div>
      <span v-if="p.kind === 'format'" class="pill muted">format</span>
      <span class="pill" :class="tone(p.status === 'terbit' ? 'aktif' : 'draft')">{{ p.status }}</span>
      <div v-if="can('cms.edit')" class="col-btns"><button class="btn sm ghost" :disabled="i === 0" @click="move(i, -1)" aria-label="Naik">▲</button><button class="btn sm ghost" :disabled="i === rows.length - 1" @click="move(i, 1)" aria-label="Turun">▼</button></div>
      <a :href="'/produk/' + p.slug" target="_blank" class="btn sm">Lihat ↗</a>
    </div>
    <p v-if="!rows.length" class="muted">Belum ada produk.</p>
  </div>
</template>
