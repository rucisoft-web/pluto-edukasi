<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { can } from '../session';
import { tgl, num, since } from '../fmt';
import { act, useList } from '../list';
import { confirmBox } from '../ui';
import Pager from '../components/Pager.vue';
const tab = ref<'ringkasan' | 'event' | 'dlq' | 'sinkron'>('ringkasan');
const a = ref<any>(null);
const E = useList('activity/events', { type: '', source: '', late: '' });
const D = useList('activity/dead-letters', { status: 'gagal' });
const S = useList('activity/sync-logs', {});
const maxA = computed(() => Math.max(1, ...(a.value?.days || []).map((d: any) => d.active)));
function go(t: any) { tab.value = t; ({ event: E, dlq: D, sinkron: S } as any)[t]?.load(1); }
async function replay(d: any) { if (await confirmBox('Proses ulang event', `Event dari ${d.source} (${d.reference}) akan diproses ulang. Event yang sudah ada (event_id sama) tidak diduplikasi.`)) { const r: any = await act(() => post(`activity/dead-letters/${d.id}/replay`, {})); if (r) { (await import('../ui')).toast(r.replay_result || 'Diproses ulang.'); D.load(); } } }
async function ignore(d: any) { if (await act(() => post(`activity/dead-letters/${d.id}/ignore`, {}), 'Ditandai diabaikan.')) D.load(); }
onMounted(async () => { a.value = await get('activity'); });
</script>
<template>
  <div class="head"><div><h1>Aktivitas & sinkronisasi</h1><p class="muted">Event dari Pluto Studio, Kelas, Marketplace, dan Player. Penerimaan idempoten berdasarkan event_id; agregasi dihitung ulang setiap malam.</p></div></div>
  <div class="tabs"><button :class="{ on: tab === 'ringkasan' }" @click="go('ringkasan')">Ringkasan</button><button :class="{ on: tab === 'event' }" @click="go('event')">Event</button><button :class="{ on: tab === 'dlq' }" @click="go('dlq')">Gagal diproses <span v-if="a?.freshness.dead_letters" class="cnt">{{ a.freshness.dead_letters }}</span></button><button :class="{ on: tab === 'sinkron' }" @click="go('sinkron')">Log sinkron</button></div>
  <template v-if="tab === 'ringkasan' && a">
    <div class="kpis"><div class="kpi"><small>Guru aktif bulanan (MAU)</small><b>{{ num(a.mau) }}</b></div><div class="kpi"><small>Event terakhir diterima</small><b class="sm">{{ since(a.freshness.last_event_received) }}</b></div><div class="kpi"><small>Agregasi terakhir</small><b class="sm">{{ since(a.freshness.last_aggregated) }}</b></div><div class="kpi"><small>Perangkat tidak sinkron &gt;72 jam</small><b>{{ a.freshness.devices_stale }} / {{ a.freshness.devices_total }}</b></div><div class="kpi"><small>Event terlambat / jam tidak wajar</small><b>{{ a.late }} / {{ a.skew }}</b></div></div>
    <div class="card"><h3>Guru aktif per hari (30 hari)</h3>
      <div class="bars"><div v-for="d in a.days" :key="d.date" class="bar" :title="`${tgl(d.date)}: ${d.active} guru, ${d.events} event`"><i :style="{ height: (d.active / maxA) * 100 + '%' }" /><span>{{ d.date.slice(8) }}</span></div></div>
    </div>
    <div class="grid2 gap-top">
      <div class="card"><h3>Per jenis event</h3><table class="tbl"><tr v-for="(v, k) in a.by_type" :key="k"><td class="mono small">{{ k }}</td><td class="num">{{ num(v) }}</td></tr></table></div>
      <div class="card"><h3>Per sumber</h3><table class="tbl"><tr v-for="(v, k) in a.by_source" :key="k"><td>{{ k }}</td><td class="num">{{ num(v) }}</td></tr></table></div>
    </div>
  </template>
  <template v-else-if="tab === 'event'">
    <div class="toolbar"><select v-model="E.f.source" @change="E.load(1)"><option value="">Semua sumber</option><option>STUDIO</option><option>KELAS</option><option>MARKETPLACE</option><option>PLAYER</option></select><input v-model="E.f.type" placeholder="Jenis event, mis. LOGIN_SUCCESS" @input="E.search" /><label class="row small"><input type="checkbox" :checked="!!E.f.late" @change="E.f.late = ($event.target as HTMLInputElement).checked ? 1 : ''; E.load(1)" /> Hanya terlambat</label></div>
    <table class="tbl"><thead><tr><th>Terjadi</th><th>Diterima</th><th>Jenis</th><th>Sumber</th><th>Guru</th><th>Sekolah</th><th>Penanda</th></tr></thead><tbody>
      <tr v-for="e in E.rows.value || []" :key="e.id"><td class="small">{{ tgl(e.occurred_at, true) }}</td><td class="small">{{ tgl(e.received_at, true) }}</td><td class="mono small">{{ e.type }}</td><td>{{ e.source }}</td><td>{{ e.user_name }}</td><td class="small">{{ e.school_name }}</td><td><span v-if="e.late" class="pill warn">terlambat</span><span v-if="e.clock_skew" class="pill bad">jam tidak wajar</span><span v-if="!e.meaningful" class="pill muted">tidak dihitung</span></td></tr>
    </tbody></table>
    <Pager :meta="E.meta.value" @go="E.load" />
  </template>
  <template v-else-if="tab === 'dlq'">
    <div class="toolbar"><select v-model="D.f.status" @change="D.load(1)"><option value="gagal">Gagal</option><option value="diputar_ulang">Sudah diproses ulang</option><option value="diabaikan">Diabaikan</option></select></div>
    <table class="tbl"><thead><tr><th>Waktu</th><th>Sumber</th><th>Referensi</th><th>Galat</th><th>Percobaan</th><th>Hasil</th><th></th></tr></thead><tbody>
      <tr v-if="D.rows.value && !D.rows.value.length"><td colspan="7" class="muted">Tidak ada event pada status ini.</td></tr>
      <tr v-for="d in D.rows.value || []" :key="d.id"><td class="small">{{ tgl(d.created_at, true) }}</td><td>{{ d.source }}</td><td class="small mono">{{ d.reference }}</td><td class="small">{{ d.error }}</td><td class="num">{{ d.attempts }}</td><td class="small">{{ d.replay_result }}</td>
        <td class="nowrap right"><template v-if="d.status === 'gagal' && can('integration.manage')"><button class="btn sm primary" @click="replay(d)">Proses ulang</button> <button class="btn sm ghost" @click="ignore(d)">Abaikan</button></template></td></tr>
    </tbody></table>
    <Pager :meta="D.meta.value" @go="D.load" />
  </template>
  <template v-else>
    <table class="tbl"><thead><tr><th>Diterima</th><th>Batch</th><th>Sumber</th><th>Perangkat</th><th class="num">Jumlah</th><th class="num">Diterima</th><th class="num">Duplikat</th><th class="num">Ditolak</th></tr></thead><tbody>
      <tr v-if="S.rows.value && !S.rows.value.length"><td colspan="8" class="muted">Belum ada batch sinkron yang tercatat. Log terisi ketika Player/aplikasi mengirim batch ke API v1.</td></tr>
      <tr v-for="s in S.rows.value || []" :key="s.id"><td class="small">{{ tgl(s.received_at, true) }}</td><td class="mono small">{{ s.batch_id }}</td><td>{{ s.source }}</td><td class="mono small">{{ s.device_code || '-' }}</td><td class="num">{{ s.count }}</td><td class="num">{{ s.accepted }}</td><td class="num">{{ s.duplicate }}</td><td class="num">{{ s.rejected }}</td></tr>
    </tbody></table>
    <Pager :meta="S.meta.value" @go="S.load" />
  </template>
</template>
