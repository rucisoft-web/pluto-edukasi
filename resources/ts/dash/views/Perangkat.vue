<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { put } from '@/api';
import { can } from '../session';
import { since, num } from '../fmt';
import { act, useList } from '../list';
import Pager from '../components/Pager.vue';
const tab = ref<'perangkat' | 'ifp'>('perangkat');
const D = useList('devices', { kind: '', stale: '', q: '' });
const I = useList('ifp', {});
async function verify(d: any, kind: string, ifp: boolean) { if (await act(() => put('devices/' + d.id, { kind, verified_ifp: ifp }), 'Status perangkat diperbarui.')) D.load(); }
function go(t: any) { tab.value = t; (t === 'ifp' ? I : D).load(1); }
onMounted(() => D.load(1));
</script>
<template>
  <div class="head"><div><h1>Perangkat & IFP</h1><p class="muted">Perangkat Player terdaftar per sekolah. Sesi baru dihitung sebagai pemanfaatan IFP bila perangkatnya terverifikasi sebagai IFP.</p></div></div>
  <div class="tabs"><button :class="{ on: tab === 'perangkat' }" @click="go('perangkat')">Perangkat</button><button :class="{ on: tab === 'ifp' }" @click="go('ifp')">Pemanfaatan IFP per sekolah</button></div>
  <template v-if="tab === 'perangkat'">
    <div class="toolbar"><select v-model="D.f.kind" @change="D.load(1)"><option value="">Semua jenis</option><option value="ifp">IFP</option><option value="laptop">Laptop</option><option value="lainnya">Lainnya</option></select><label class="row small"><input type="checkbox" :checked="!!D.f.stale" @change="D.f.stale = ($event.target as HTMLInputElement).checked ? 1 : ''; D.load(1)" /> Tidak sinkron &gt;72 jam</label></div>
    <table class="tbl"><thead><tr><th>Kode</th><th>Label</th><th>Sekolah</th><th>Jenis</th><th>Terverifikasi IFP</th><th>Sinkron terakhir</th><th class="num">Sesi 30 hari</th><th></th></tr></thead><tbody>
      <tr v-for="d in D.rows.value || []" :key="d.id"><td class="mono small">{{ d.device_code }}</td><td>{{ d.label }}</td><td class="small">{{ d.school?.name }}</td><td>{{ d.kind }}</td><td><span class="pill" :class="d.verified_ifp ? 'ok' : 'muted'">{{ d.verified_ifp ? 'ya' : 'belum' }}</span></td><td class="small">{{ since(d.last_sync_at) }}</td><td class="num">{{ d.sessions_30 }}</td>
        <td class="nowrap right"><template v-if="can('master.edit')"><button v-if="!d.verified_ifp" class="btn sm" @click="verify(d, 'ifp', true)">Verifikasi IFP</button><button v-else class="btn sm ghost" @click="verify(d, d.kind, false)">Cabut verifikasi</button></template></td></tr>
    </tbody></table>
    <Pager :meta="D.meta.value" @go="D.load" />
  </template>
  <template v-else>
    <p class="small muted">{{ I.extra.value.note }}</p>
    <table class="tbl"><thead><tr><th>Sekolah</th><th>Kecamatan</th><th class="num">IFP terverifikasi</th><th class="num">Sesi di IFP (30 hari)</th><th class="num">Sesi perangkat lain</th></tr></thead><tbody>
      <tr v-for="s in I.rows.value || []" :key="s.id"><td><RouterLink :to="'/sekolah/' + s.id">{{ s.name }}</RouterLink><div class="small mono">{{ s.npsn }}</div></td><td>{{ s.kecamatan }}</td><td class="num">{{ s.ifp_count }}</td><td class="num">{{ num(s.ifp_sessions) }}</td><td class="num">{{ num(s.non_ifp_sessions) }}</td></tr>
    </tbody></table>
  </template>
</template>
