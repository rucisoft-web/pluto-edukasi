<script setup lang="ts">
import { onMounted } from 'vue';
import { session } from '../dash/session';
import { useList } from '../dash/list';
import Pager from '../dash/components/Pager.vue';
const L = useList('gov/schools', { q: '', level: '' });
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Sekolah</h1><p class="muted">Sekolah dalam scope Anda dengan ringkasan partisipasi dan pemanfaatan.</p></div></div>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari nama / NPSN" @input="L.search" /><select v-model="L.f.level" @change="L.load(1)"><option value="">Semua jenjang</option><option v-for="(t, k) in session.me!.labels.levels" :key="k" :value="k">{{ t }}</option></select></div>
  <table class="tbl"><thead><tr><th>Sekolah</th><th>Jenjang</th><th>Kecamatan</th><th class="num">Peserta</th><th class="num">Aktif 30 hari</th><th class="num">Materi</th><th class="num">IFP</th><th>Peta</th></tr></thead><tbody>
    <tr v-for="s in L.rows.value || []" :key="s.id"><td><RouterLink :to="'/sekolah/' + s.id">{{ s.name }}</RouterLink><div class="small mono">{{ s.npsn }}</div></td><td>{{ (s.level || '').toUpperCase() }}</td><td>{{ s.kecamatan }}</td><td class="num">{{ s.participants }}</td><td class="num">{{ s.active_30 }}</td><td class="num">{{ s.contents }}</td><td class="num">{{ s.ifp }}</td><td><span class="pill" :class="s.mapped ? 'ok' : 'muted'">{{ s.mapped ? 'terpetakan' : 'belum' }}</span></td></tr>
  </tbody></table>
  <Pager :meta="L.meta.value" @go="L.load" />
</template>
