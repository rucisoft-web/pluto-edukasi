<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { label } from '../session';
import { tgl, since, tone } from '../fmt';
import Kpis from '../components/Kpis.vue';
import ClassDist from '../components/ClassDist.vue';
const d = ref<any>(null);
const program = ref<number | ''>('');
async function load() { d.value = await get('dashboard' + (program.value ? '?program_id=' + program.value : '')); }
onMounted(load);
</script>
<template>
  <div v-if="d">
    <div class="head">
      <div><h1>Beranda</h1><p class="muted">{{ d.program ? d.program.name : 'Semua program' }}</p></div>
      <select v-model="program" @change="load" style="width:auto"><option value="">Semua program</option><option v-for="p in d.programs" :key="p.id" :value="p.id">{{ p.code }} · {{ p.name }}</option></select>
    </div>
    <div class="stat-row">
      <div class="stat"><b>{{ d.counts.schools }}</b><span>Sekolah terdaftar</span></div>
      <div class="stat"><b>{{ d.counts.unmapped }}</b><span>Sekolah belum dipetakan</span></div>
      <div class="stat"><b>{{ d.counts.teachers }}</b><span>Guru</span></div>
      <div class="stat"><b>{{ d.counts.pending }}</b><span>Menunggu verifikasi</span></div>
      <div class="stat"><b>{{ d.counts.alerts }}</b><span>Alert terbuka</span></div>
      <div class="stat"><b>{{ d.counts.active_contracts }}</b><span>Kontrak aktif <small v-if="d.counts.expiring">({{ d.counts.expiring }} segera berakhir)</small></span></div>
    </div>
    <h2>Indikator kinerja</h2>
    <Kpis :kpis="d.kpis" />
    <div class="split">
      <div class="card">
        <h3>Workshop terdekat</h3>
        <table class="tbl"><tbody>
          <tr v-for="w in d.upcoming" :key="w.id"><td><RouterLink :to="'/workshop/' + w.id">{{ w.code }}</RouterLink><div class="small muted">{{ w.name }}</div></td><td class="small">{{ tgl(w.start_at) }}</td><td><span class="pill" :class="tone(w.status)">{{ label('workshop', w.status) }}</span></td><td class="small">{{ w.seated ?? '' }}<span v-if="w.capacity">/{{ w.capacity }}</span></td></tr>
          <tr v-if="!d.upcoming.length"><td class="muted">Tidak ada workshop terjadwal.</td></tr>
        </tbody></table>
      </div>
      <div class="card">
        <h3>Klasifikasi aktivitas guru</h3>
        <ClassDist :classes="d.classes" />
        <h3>Kesegaran data</h3>
        <ul class="plain small" v-if="d.freshness">
          <li>Event terakhir diterima: <b>{{ since(d.freshness.last_event_received) }}</b></li>
          <li>Agregasi terakhir: <b>{{ since(d.freshness.last_aggregated) }}</b></li>
          <li>Perangkat belum sinkron &gt; 72 jam: <b>{{ d.freshness.devices_stale }}</b> dari {{ d.freshness.devices_total }}</li>
          <li>Dead-letter belum diproses: <b>{{ d.freshness.dead_letters }}</b> <RouterLink v-if="d.freshness.dead_letters" to="/aktivitas?tab=dlq">lihat</RouterLink></li>
        </ul>
      </div>
    </div>
  </div>
  <div v-else class="center-fill muted">Memuat…</div>
</template>
