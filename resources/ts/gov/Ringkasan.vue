<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { get } from '@/api';
import { session } from '../dash/session';
import { num, since } from '../dash/fmt';
import Kpis from '../dash/components/Kpis.vue';
import ClassDist from '../dash/components/ClassDist.vue';
const d = ref<any>(null); const program = ref<number | ''>('');
const sc = session.me!.scope;
async function load() { d.value = await get('gov/dashboard' + (program.value ? '?program_id=' + program.value : '')); }
const regions = computed(() => [...(d.value?.by_region || [])].sort((a, b) => (b.pct ?? -1) - (a.pct ?? -1)));
const col = (p: number | null) => (p === null ? 'abu' : p >= 75 ? 'hijau' : p >= 50 ? 'kuning' : 'merah');
onMounted(load);
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <template v-else>
    <div class="head"><div><h1>Ringkasan program</h1><p class="muted">{{ d.program?.name }} · data agregat sesuai scope Anda · diperbarui {{ since(d.freshness?.last_aggregated) }}</p></div>
      <select v-if="d.programs.length > 1" v-model="program" @change="load" style="width:auto"><option value="">Program aktif</option><option v-for="p in d.programs" :key="p.id" :value="p.id">{{ p.code }}</option></select></div>
    <div class="stat-row">
      <div class="stat"><b>{{ num(d.counts.schools_participating) }}</b><span>Sekolah berpartisipasi dari {{ num(d.counts.schools) }}</span></div>
      <div class="stat"><b>{{ num(d.counts.teachers) }}</b><span>Guru peserta</span></div>
      <div class="stat"><b>{{ d.counts.workshops_done }} / {{ d.counts.workshops_planned }}</b><span>Workshop terlaksana</span></div>
      <div class="stat"><b>{{ num(d.counts.contents) }}</b><span>Materi buatan guru</span></div>
      <div class="stat"><b>{{ num(d.counts.ifp) }}</b><span>IFP terverifikasi</span></div>
    </div>
    <h2>Indikator kinerja program</h2>
    <Kpis :kpis="d.kpis" />
    <div class="split">
      <div class="card"><h3>Guru aktif 30 hari per kecamatan</h3>
        <table class="tbl"><thead><tr><th>Wilayah</th><th class="num">Sekolah</th><th class="num">Guru</th><th class="num">Aktif</th><th style="width:40%">%</th></tr></thead><tbody>
          <tr v-for="r in regions" :key="r.id"><td>{{ r.name }}</td><td class="num">{{ r.schools }}</td><td class="num">{{ r.teachers }}</td><td class="num">{{ r.active_30 }}</td><td><div class="meter" :class="col(r.pct)"><i :style="{ width: (r.pct ?? 0) + '%' }" /><span>{{ r.pct ?? '-' }}%</span></div></td></tr>
        </tbody></table></div>
      <div class="card"><h3>Klasifikasi aktivitas guru</h3><ClassDist :classes="d.classes" />
        <p class="small muted gap-top">Data agregat. {{ sc.detail ? 'Anda dapat membuka daftar guru per sekolah sesuai scope.' : 'Scope Anda tidak mencakup data individu guru.' }}</p>
        <RouterLink to="/peta" class="btn sm primary gap-top">🗺️ Lihat peta</RouterLink></div>
    </div>
  </template>
</template>
