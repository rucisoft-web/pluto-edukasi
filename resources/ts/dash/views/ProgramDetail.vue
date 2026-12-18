<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, put } from '@/api';
import { can, label } from '../session';
import { tgl, rp, num, tone } from '../fmt';
import { act } from '../list';
import Kpis from '../components/Kpis.vue';
import Modal from '../components/Modal.vue';
const id = Number(useRoute().params.id);
const d = ref<any>(null);
async function load() { d.value = await get('programs/' + id); }
onMounted(load);
const tg = ref<any>(null);
function editTargets() {
  const t: Record<string, any> = {};
  for (const def of d.value.definitions) { const cur = d.value.targets.find((x: any) => x.kpi_id === def.id); t[def.code] = cur ? cur.value : def.default_target; }
  tg.value = reactive({ period: '2026/2027', targets: t });
}
async function saveTargets() { if (await act(() => put(`programs/${id}/targets`, tg.value), 'Target KPI tersimpan sebagai versi baru.')) { tg.value = null; load(); } }
</script>
<template>
  <div v-if="d">
    <RouterLink to="/program" class="back">‹ Program</RouterLink>
    <div class="head"><div><h1>{{ d.program.name }}</h1><p class="muted">{{ d.program.code }} · {{ d.program.region?.name }} · {{ tgl(d.program.period_start) }}–{{ tgl(d.program.period_end) }}</p></div>
      <button v-if="can('workshop.edit')" class="btn" @click="editTargets">Atur target KPI</button></div>
    <div class="stat-row">
      <div class="stat"><b>{{ num(d.program.target_teachers) }}</b><span>Target guru</span></div>
      <div class="stat"><b>{{ d.workshops.length }} / {{ d.program.target_workshops }}</b><span>Workshop direncanakan</span></div>
      <div class="stat"><b>{{ rp(d.program.budget) }}</b><span>Anggaran</span></div>
      <div class="stat"><b>{{ (d.program.levels || []).map((l: string) => l.toUpperCase()).join(', ') }}</b><span>Jenjang sasaran</span></div>
    </div>
    <h2>KPI program</h2>
    <Kpis :kpis="d.kpis" />
    <p class="hint">Rumus KPI berversi. Penyebut 0 ditampilkan N/A, bukan 0%. Cohort dihitung dari ID guru unik (guru yang ikut dua angkatan tetap dihitung satu).</p>
    <h2>Angkatan</h2>
    <table class="tbl"><thead><tr><th>Kode</th><th>Nama</th><th>Tanggal</th><th>Status</th><th class="num">Peserta</th></tr></thead><tbody>
      <tr v-for="w in d.workshops" :key="w.id"><td class="mono"><RouterLink :to="'/workshop/' + w.id">{{ w.code }}</RouterLink></td><td>{{ w.name }}</td><td class="small">{{ tgl(w.start_at) }}</td><td><span class="pill" :class="tone(w.status)">{{ label('workshop', w.status) }}</span></td><td class="num">{{ w.seated }} / {{ w.capacity }}</td></tr>
    </tbody></table>
    <Modal v-if="tg" title="Target KPI" @close="tg = null">
      <label class="field"><span>Periode</span><input v-model="tg.period" /></label>
      <div class="fgrid"><label v-for="def in d.definitions" :key="def.id" class="field"><span>{{ def.name }} ({{ def.unit }})</span><input type="number" step="0.1" v-model="tg.targets[def.code]" /></label></div>
      <p class="hint">Perubahan target disimpan sebagai versi baru; versi lama tetap tercatat.</p>
      <template #foot><button class="btn primary" @click="saveTargets">Simpan versi baru</button></template>
    </Modal>
  </div>
</template>
