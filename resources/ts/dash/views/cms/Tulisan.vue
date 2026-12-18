<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { get } from '@/api';
import { useRoute } from 'vue-router';
import { can } from '../../session';
import { tgl, tone } from '../../fmt';
import { label } from '../../session';
import { useList } from '../../list';
import Pager from '../../components/Pager.vue';
const route = useRoute();
const kind = computed(() => (route.path.startsWith('/cms/halaman') ? 'halaman' : 'berita'));
const rep = computed(() => route.path.startsWith('/cms/laporan'));
const L = useList('cms/posts', { kind: kind.value, jenis: rep.value ? 'laporan' : '', status: '', q: '' });
const todo = ref<any[]>([]);
async function loadTodo() { todo.value = rep.value ? (await get('cms/workshops?reportable=1')).data.filter((w: any) => !w.reports && w.status !== 'berlangsung') : []; }
watch(() => route.path, () => { L.f.kind = kind.value; L.f.jenis = rep.value ? 'laporan' : ''; L.load(1); loadTodo(); });
onMounted(() => { L.load(); loadTodo(); });
</script>
<template>
  <div class="head"><div><RouterLink to="/cms" class="small">‹ Situs & CMS</RouterLink><h1>{{ rep ? 'Laporan workshop' : kind === 'berita' ? 'Berita' : 'Halaman informasi' }}</h1>
    <p class="muted">{{ rep ? 'Artikel hasil pelaksanaan workshop yang terhubung ke data workshop, lengkap dengan galeri foto kegiatan. Tampil di halaman Laporan kegiatan (/kegiatan) dan daftar berita.' : kind === 'berita' ? 'Kabar dan pengumuman. Berita bisa dijadwalkan terbit, dikaitkan ke produk, dan diberi galeri foto.' : 'Halaman tetap seperti Tentang dan Kebijakan privasi. Centang "tampil di menu" agar muncul di kaki situs.' }}</p></div>
    <div class="row"><a v-if="rep" href="/kegiatan" target="_blank" class="btn">Lihat di situs ↗</a>
    <RouterLink v-if="can('cms.edit')" :to="'/cms/tulisan/baru?kind=' + kind + (rep && todo[0] ? '&workshop=' + todo[0].id : '')" class="btn primary">+ {{ rep ? 'Laporan' : kind === 'berita' ? 'Berita' : 'Halaman' }}</RouterLink></div></div>
  <div v-if="rep && todo.length" class="card">
    <h3>Workshop selesai yang belum punya laporan ({{ todo.length }})</h3>
    <div class="tbl-wrap"><table class="tbl"><tbody>
      <tr v-for="w in todo.slice(0, 8)" :key="w.id"><td class="mono small">{{ w.code }}</td><td>{{ w.name }}</td><td class="small">{{ tgl(w.start_at) }}</td><td><span class="pill" :class="tone(w.status)">{{ label('workshop', w.status) }}</span></td>
        <td class="right"><RouterLink v-if="can('cms.edit')" :to="'/cms/tulisan/baru?kind=berita&workshop=' + w.id" class="btn sm">Tulis laporan</RouterLink></td></tr>
    </tbody></table></div>
    <p v-if="todo.length > 8" class="small muted">dan {{ todo.length - 8 }} workshop lainnya.</p>
  </div>
  <div class="toolbar">
    <input v-model="L.f.q" placeholder="Cari judul…" @input="L.search" />
    <select v-if="kind === 'berita' && !rep" v-model="L.f.jenis" @change="L.load(1)"><option value="">Semua jenis</option><option value="umum">Berita umum</option><option value="laporan">Laporan workshop</option></select>
    <select v-model="L.f.status" @change="L.load(1)"><option value="">Semua status</option><option value="terbit">Terbit</option><option value="draf">Draf</option></select>
  </div>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th></th><th>Judul</th><th v-if="kind === 'berita'">{{ rep ? 'Workshop' : 'Produk / workshop' }}</th><th v-if="kind === 'berita'">Foto</th><th>{{ kind === 'berita' ? 'Terbit' : 'Menu' }}</th><th>Status</th><th>Diubah</th></tr></thead><tbody>
    <tr v-for="p in L.rows.value || []" :key="p.id">
      <td style="width:76px"><img v-if="p.cover" :src="p.cover" alt="" class="tthumb" /><span v-else class="tthumb ph">{{ p.workshop ? '📸' : kind === 'berita' ? '📰' : '📄' }}</span></td>
      <td><RouterLink :to="'/cms/tulisan/' + p.id"><b>{{ p.title }}</b></RouterLink><div class="small muted">{{ p.public_url }}{{ p.author ? ' · ' + p.author : '' }}</div></td>
      <td v-if="kind === 'berita'" class="small"><template v-if="p.workshop"><RouterLink :to="'/workshop/' + p.workshop.id" class="mono">{{ p.workshop.code }}</RouterLink><span class="pill s-aktif" style="margin-left:4px">laporan</span></template><template v-else>{{ p.product || '-' }}</template></td>
      <td v-if="kind === 'berita'" class="small">{{ p.photos ? '📷 ' + p.photos : '-' }}</td>
      <td class="small">{{ kind === 'berita' ? (p.published_at ? tgl(p.published_at, true) : '-') : (p.in_menu ? 'tampil' : '-') }}</td>
      <td><span class="pill" :class="tone(p.live ? 'aktif' : p.status === 'terbit' ? 'menunggu' : 'draft')">{{ p.live ? 'terbit' : p.status === 'terbit' ? 'terjadwal' : 'draf' }}</span></td>
      <td class="small">{{ tgl(p.updated_at, true) }}</td>
    </tr>
    <tr v-if="L.rows.value && !L.rows.value.length"><td colspan="7" class="muted">Belum ada {{ rep ? 'laporan workshop' : kind }}.</td></tr>
  </tbody></table></div>
  <Pager :meta="L.meta.value" @go="L.load" />
</template>
