<script setup lang="ts">
import { onMounted } from 'vue';
import { label, session } from '../dash/session';
import { tgl, tone } from '../dash/fmt';
import { useList } from '../dash/list';
import Pager from '../dash/components/Pager.vue';
const L = useList('gov/teachers', { q: '', activity: '' });
const ok = session.me!.scope.detail;
onMounted(() => { if (ok) L.load(1); });
</script>
<template>
  <div class="head"><div><h1>Guru peserta</h1><p class="muted">Data individu minimal (nama, sekolah, status, aktivitas) sesuai perjanjian berbagi data. Akses tercatat di jejak audit.</p></div></div>
  <p v-if="!ok" class="notice">Scope akses Anda bersifat agregat. Data individu guru hanya tersedia bagi petugas pembinaan (dinas/pengawas) sesuai perjanjian berbagi data.</p>
  <template v-else>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari nama / sekolah" @input="L.search" /><select v-model="L.f.activity" @change="L.load(1)"><option value="">Semua aktivitas</option><option v-for="k in ['sangat_aktif', 'aktif', 'kurang_aktif', 'tidak_aktif', 'dormant', 'login_saja', 'belum_login', 'belum_sinkron']" :key="k" :value="k">{{ label('activity', k) }}</option></select></div>
  <table class="tbl"><thead><tr><th>Nama</th><th>Sekolah</th><th>Workshop</th><th>Status</th><th>Aktivitas</th><th class="num">Hari aktif 30</th><th>Aktif terakhir</th></tr></thead><tbody>
    <tr v-for="t in L.rows.value || []" :key="t.user_id"><td>{{ t.name }}</td><td class="small">{{ t.school }}<div class="mono">{{ t.npsn }}</div></td><td>{{ t.workshop }}</td><td class="small">{{ t.status }}</td><td><span class="pill" :class="tone(t.activity)">{{ label('activity', t.activity) }}</span></td><td class="num">{{ t.active_days_30 }}</td><td class="small">{{ t.last_active ? tgl(t.last_active) : '-' }}</td></tr>
  </tbody></table>
  <Pager :meta="L.meta.value" @go="L.load" />
  </template>
</template>
