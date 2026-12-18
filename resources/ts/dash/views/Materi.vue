<script setup lang="ts">
import { onMounted } from 'vue';
import { put } from '@/api';
import { can } from '../session';
import { tgl, num } from '../fmt';
import { act, useList } from '../list';
import { promptBox } from '../ui';
import Pager from '../components/Pager.vue';
const L = useList('contents', { q: '', subject: '', status: '', excluded: '' });
async function toggle(c: any) {
  if (c.excluded) { if (await act(() => put('contents/' + c.id, { excluded: false }), 'Materi dihitung kembali.')) L.load(); return; }
  const reason = await promptBox('Keluarkan dari perhitungan KPI', c.title, 'mis. duplikat, materi uji coba, bukan karya guru');
  if (reason && (await act(() => put('contents/' + c.id, { excluded: true, reason }), 'Materi dikeluarkan dari KPI.'))) L.load();
}
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Materi</h1><p class="muted">Materi buatan guru dari Pluto Studio. Materi yang divalidasi dihitung dalam KPI produktivitas; satu materi dihitung sekali meski punya banyak versi.</p></div></div>
  <div v-if="L.extra.value.summary" class="kpis"><div class="kpi"><small>Total materi</small><b>{{ num(L.extra.value.summary.total) }}</b></div><div class="kpi"><small>Tervalidasi</small><b>{{ num(L.extra.value.summary.validated) }}</b></div><div class="kpi"><small>Dikeluarkan</small><b>{{ num(L.extra.value.summary.excluded) }}</b></div></div>
  <div v-if="L.extra.value.summary" class="chips gap-top"><button v-for="(n, s) in L.extra.value.summary.by_subject" :key="s" class="pill" :class="{ ok: L.f.subject === s }" @click="L.f.subject = L.f.subject === s ? '' : s; L.load(1)">{{ s }} · {{ n }}</button></div>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari judul" @input="L.search" /><select v-model="L.f.status" @change="L.load(1)"><option value="">Semua status</option><option value="draft">Draft</option><option value="validated">Tervalidasi</option><option value="published">Terbit</option></select><select v-model="L.f.excluded" @change="L.load(1)"><option value="">Semua</option><option value="0">Dihitung</option><option value="1">Dikeluarkan</option></select></div>
  <table class="tbl"><thead><tr><th>Judul</th><th>Mapel</th><th>Guru</th><th>Sekolah</th><th>Status</th><th>Validasi</th><th class="num">Versi</th><th></th></tr></thead><tbody>
    <tr v-for="c in L.rows.value || []" :key="c.id" :class="{ dim: c.excluded }"><td>{{ c.title }}<div class="small muted">{{ c.type }} · {{ (c.level || '').toUpperCase() }}</div></td><td>{{ c.subject }}</td><td class="small">{{ c.creator?.name }}</td><td class="small">{{ c.school?.name }}</td><td><span class="pill" :class="c.status === 'validated' ? 'ok' : 'muted'">{{ c.status }}</span><div v-if="c.excluded" class="small bad-text">dikeluarkan: {{ c.excluded_reason }}</div></td><td class="small">{{ c.validated_at ? tgl(c.validated_at) + ' · ' + (c.validated_by_name || '') : '-' }}</td><td class="num">{{ c.version_count }}</td>
      <td class="right"><button v-if="can('master.edit')" class="btn sm ghost" @click="toggle(c)">{{ c.excluded ? 'Hitung lagi' : 'Keluarkan' }}</button></td></tr>
  </tbody></table>
  <Pager :meta="L.meta.value" @go="L.load" />
</template>
