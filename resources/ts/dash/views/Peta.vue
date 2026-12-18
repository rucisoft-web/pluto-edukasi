<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { session, can, label } from '../session';
import { tgl, since, qs } from '../fmt';
import { act, useList } from '../list';
import { promptBox } from '../ui';
import MapView from '../components/MapView.vue';
import Modal from '../components/Modal.vue';
import Pager from '../components/Pager.vue';

const tab = ref<'peta' | 'antrean' | 'log'>('peta');
const f = reactive<any>({ layer: 'aktivitas', level: null, ifp_only: false });
const data = ref<any>(null);
const sel = ref<any>(null);
const LAYERS = [{ v: 'peserta', l: 'Peserta workshop' }, { v: 'akses', l: 'Akses aktif' }, { v: 'aktivitas', l: 'Aktivitas 30 hari' }, { v: 'materi', l: 'Produktivitas materi' }, { v: 'ifp', l: 'Pemanfaatan IFP' }, { v: 'pembinaan', l: 'Perlu pembinaan (alert)' }];
async function load() { data.value = await get('map' + qs({ ...f, ifp_only: f.ifp_only ? 1 : '' })); }
const U = useList('map/unmapped', { status: '', q: '' });
const LG = useList('map/log', {});
const fix = ref<any>(null); const pt = ref<{ lat: number; lng: number } | null>(null); const src = ref('verifikasi manual peta');
function openFix(s: any) { fix.value = s; pt.value = s.lat ? { lat: +s.lat, lng: +s.lng } : null; }
async function geocode(s: any) { const r: any = await act(() => post(`schools/${s.id}/geocode`, {})); if (r) { (await import('../ui')).toast(r.status === 'selesai' ? 'Geocoding berhasil, titik menunggu verifikasi.' : (r.error || 'Permintaan geocoding dicatat.'), r.status === 'selesai' ? 'ok' : 'info'); U.load(); } }
async function save() {
  if (!pt.value) return;
  const reason = await promptBox('Simpan titik lokasi', `Titik ${pt.value.lat.toFixed(5)}, ${pt.value.lng.toFixed(5)} akan ditandai terverifikasi.`, 'Dasar verifikasi, mis. kunjungan lapangan / konfirmasi operator');
  if (!reason) return;
  if (await act(() => post(`schools/${fix.value.id}/location`, { ...pt.value, source: src.value, reason }), 'Lokasi sekolah terverifikasi.')) { fix.value = null; U.load(); load(); }
}
async function reject(s: any) { const reason = await promptBox('Tolak usulan lokasi', s.name); if (reason && (await act(() => post(`schools/${s.id}/location/reject`, { reason }), 'Usulan ditolak.'))) U.load(); }
function go(t: any) { tab.value = t; if (t === 'antrean') U.load(1); if (t === 'log') LG.load(1); }
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Peta sekolah</h1><p class="muted">Hanya sekolah dengan koordinat terverifikasi yang tampil. Sekolah tanpa titik masuk antrean verifikasi, tidak diletakkan di titik tengah kecamatan.</p></div></div>
  <div class="tabs"><button :class="{ on: tab === 'peta' }" @click="go('peta')">Peta</button><button :class="{ on: tab === 'antrean' }" @click="go('antrean')">Antrean lokasi <span v-if="data?.unmapped" class="cnt">{{ data.unmapped }}</span></button><button :class="{ on: tab === 'log' }" @click="go('log')">Riwayat perubahan</button></div>
  <template v-if="tab === 'peta'">
    <div class="toolbar">
      <select v-model="f.layer" @change="load"><option v-for="l in LAYERS" :key="l.v" :value="l.v">{{ l.l }}</option></select>
      <select v-model="f.level" @change="load"><option :value="null">Semua jenjang</option><option v-for="(t, k) in session.me!.labels.levels" :key="k" :value="k">{{ t }}</option></select>
      <label class="row small"><input type="checkbox" v-model="f.ifp_only" @change="load" /> Hanya sekolah ber-IFP</label>
      <span class="spacer" /><span v-if="data" class="small muted">{{ data.schools.length }} titik · {{ data.unmapped }} belum terpetakan · data {{ since(data.generated_at) }}</span>
    </div>
    <div class="legend small"><span><i style="background:#12814B" /> ≥75% guru aktif</span><span><i style="background:#FDB913" /> 50–74%</span><span><i style="background:#C0392B" /> &lt;50%</span><span><i style="background:#8A97AD" /> belum ada guru berakses</span></div>
    <div class="map-wrap">
      <MapView v-if="data" :points="data.schools" :maps-key="session.me!.config.maps_key" height="560px" @select="sel = $event" />
      <aside v-if="sel" class="map-side card">
        <div class="row between"><b>{{ sel.name }}</b><button class="btn ghost sm" @click="sel = null">✕</button></div>
        <div class="small muted">{{ sel.npsn }} · {{ (sel.level || '').toUpperCase() }} · {{ sel.kecamatan }}</div>
        <dl class="dl small gap-top"><dt>Peserta</dt><dd>{{ sel.participants }}</dd><dt>Akses aktif</dt><dd>{{ sel.access_active }}</dd><dt>Aktif 30 hari</dt><dd>{{ sel.active_30 }} ({{ sel.active_pct ?? '-' }}%)</dd><dt>Materi</dt><dd>{{ sel.contents }}</dd><dt>IFP</dt><dd>{{ sel.ifp }}</dd><dt>Sinkron terakhir</dt><dd>{{ sel.last_sync ? since(sel.last_sync) : '-' }}</dd><dt>Alert terbuka</dt><dd>{{ sel.alerts }}</dd></dl>
        <RouterLink :to="'/sekolah/' + sel.id" class="btn sm primary gap-top">Buka profil sekolah</RouterLink>
      </aside>
    </div>
  </template>
  <template v-else-if="tab === 'antrean'">
    <div class="toolbar"><select v-model="U.f.status" @change="U.load(1)"><option value="">Semua status</option><option value="none">Belum ada titik</option><option value="pending">Usulan menunggu</option><option value="rejected">Ditolak</option></select><input v-model="U.f.q" placeholder="Cari nama / NPSN" @input="U.search" /></div>
    <table class="tbl"><thead><tr><th>Sekolah</th><th>Kecamatan</th><th>Alamat</th><th>Status lokasi</th><th>Geocoding terakhir</th><th></th></tr></thead><tbody>
      <tr v-if="U.rows.value && !U.rows.value.length"><td colspan="6" class="muted">Semua sekolah sudah terpetakan.</td></tr>
      <tr v-for="s in U.rows.value || []" :key="s.id"><td><RouterLink :to="'/sekolah/' + s.id">{{ s.name }}</RouterLink><div class="small mono">{{ s.npsn }}</div></td><td>{{ s.region?.name }}</td><td class="small">{{ s.address }}</td>
        <td><span class="pill" :class="s.location_status === 'pending' ? 'warn' : 'muted'">{{ s.location_status }}</span><div v-if="s.location_source" class="small muted">{{ s.location_source }}</div></td>
        <td class="small">{{ s.last_geocode ? s.last_geocode.status + ' · ' + tgl(s.last_geocode.created_at) : '-' }}</td>
        <td class="nowrap right"><template v-if="can('gis.edit')"><button class="btn sm" @click="geocode(s)">Geocode</button> <button class="btn sm primary" @click="openFix(s)">Tentukan titik</button> <button v-if="s.location_status === 'pending'" class="btn sm ghost" @click="reject(s)">Tolak</button></template></td></tr>
    </tbody></table>
    <Pager :meta="U.meta.value" @go="U.load" />
  </template>
  <template v-else>
    <table class="tbl"><thead><tr><th>Waktu</th><th>Sekolah</th><th>Dari</th><th>Ke</th><th>Sumber</th><th>Alasan</th><th>Oleh</th></tr></thead><tbody>
      <tr v-for="l in LG.rows.value || []" :key="l.id"><td class="small">{{ tgl(l.created_at, true) }}</td><td>{{ l.school_name }}<div class="small mono">{{ l.npsn }}</div></td><td class="small">{{ l.old_status }} {{ l.old_lat ? `(${l.old_lat}, ${l.old_lng})` : '' }}</td><td class="small">{{ l.new_status }} {{ l.new_lat ? `(${l.new_lat}, ${l.new_lng})` : '' }}</td><td class="small">{{ l.source }}</td><td class="small">{{ l.reason }}</td><td class="small">{{ l.actor?.name }}</td></tr>
    </tbody></table>
    <Pager :meta="LG.meta.value" @go="LG.load" />
  </template>
  <Modal v-if="fix" :title="'Tentukan titik: ' + fix.name" wide @close="fix = null">
    <p class="small muted">Klik peta untuk menaruh titik. {{ fix.address }}, {{ fix.village }}, Kec. {{ fix.region?.name }}.</p>
    <MapView :points="pt ? [{ ...fix, lat: pt.lat, lng: pt.lng, color: 'biru' }] : []" :maps-key="session.me!.config.maps_key" :center="pt ? [pt.lat, pt.lng] : [-7.03, 107.6]" :zoom="pt ? 15 : 11" height="380px" pick @pick="pt = $event" />
    <div class="fgrid gap-top"><label class="field half"><span>Lintang</span><input type="number" step="0.000001" :value="pt?.lat" @change="pt = { lat: +($event.target as HTMLInputElement).value, lng: pt?.lng ?? 107.6 }" /></label><label class="field half"><span>Bujur</span><input type="number" step="0.000001" :value="pt?.lng" @change="pt = { lat: pt?.lat ?? -7, lng: +($event.target as HTMLInputElement).value }" /></label><label class="field"><span>Sumber</span><select v-model="src"><option>verifikasi manual peta</option><option>kunjungan lapangan</option><option>konfirmasi operator sekolah</option><option>Google Geocoding</option></select></label></div>
    <template #foot><button class="btn" @click="fix = null">Batal</button><button class="btn primary" :disabled="!pt" @click="save">Simpan & verifikasi</button></template>
  </Modal>
</template>
