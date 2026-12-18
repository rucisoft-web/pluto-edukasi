<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, post, put } from '@/api';
import { can, label, session } from '../session';
import { tgl, since, tone } from '../fmt';
import { act } from '../list';
import { promptBox } from '../ui';
import Modal from '../components/Modal.vue';
import MapView from '../components/MapView.vue';
import ClassDist from '../components/ClassDist.vue';
const id = Number(useRoute().params.id);
const d = ref<any>(null);
const tab = ref('ringkasan');
async function load() { d.value = await get('schools/' + id); }
onMounted(load);
const loc = ref<any>(null);
function openLoc() { const s = d.value.school; loc.value = { lat: s.lat ?? '', lng: s.lng ?? '', source: 'verifikasi lapangan', reason: '', accuracy: '' }; }
async function saveLoc() { if (await act(() => post(`schools/${id}/location`, loc.value), 'Lokasi sekolah diverifikasi.')) { loc.value = null; load(); } }
async function geocode() { const r: any = await act(() => post(`schools/${id}/geocode`), 'Permintaan geocoding diproses.'); if (r) { load(); } }
async function rejectLoc() { const reason = await promptBox('Tolak usulan lokasi', 'Koordinat usulan tidak dipakai di peta.'); if (reason && (await act(() => post(`schools/${id}/location/reject`, { reason }), 'Usulan ditolak.'))) load(); }
const dev = ref<any>(null);
async function saveDev() { if (await act(() => (dev.value.id ? put(`schools/${id}/devices/${dev.value.id}`, dev.value) : post(`schools/${id}/devices`, dev.value)), 'Perangkat tersimpan.')) { dev.value = null; load(); } }
const cred = ref<any>(null);
async function credential(x: any) { const r: any = await act(() => post(`schools/${id}/devices/${x.id}/credential`)); if (r) cred.value = r; }
const edit = ref<any>(null);
async function saveSchool() { if (await act(() => put('schools/' + id, edit.value), 'Data sekolah diperbarui.')) { edit.value = null; load(); } }
</script>
<template>
  <div v-if="d">
    <RouterLink to="/sekolah" class="back">‹ Sekolah</RouterLink>
    <div class="head"><div><h1>{{ d.school.name }}</h1><p class="muted"><span class="mono">NPSN {{ d.school.npsn }}</span> · {{ d.school.level.toUpperCase() }} {{ d.school.ownership }} · {{ d.chain.map((c: any) => c.name).join(' › ') }}</p></div>
      <button v-if="can('master.edit')" class="btn sm" @click="edit = { ...d.school }">Ubah data</button></div>
    <div class="stat-row">
      <div class="stat"><b>{{ d.teachers.filter((t: any) => !t.valid_to).length }}</b><span>Guru tercatat</span></div>
      <div class="stat"><b>{{ d.activity.active_30 }}</b><span>Guru aktif 30 hari</span></div>
      <div class="stat"><b>{{ d.activity.contents }}</b><span>Materi (non-uji)</span></div>
      <div class="stat"><b>{{ d.activity.ifp_sessions_30 }}</b><span>Sesi di IFP 30 hari</span></div>
      <div class="stat"><b>{{ since(d.activity.last_sync) }}</b><span>Sinkron perangkat terakhir</span></div>
    </div>
    <div class="tabs"><button v-for="[k, l] in [['ringkasan','Ringkasan'],['guru','Guru & peserta'],['perangkat','Perangkat'],['lokasi','Lokasi'],['riwayat','Riwayat']]" :key="k" :class="{ on: tab === k }" @click="tab = k">{{ l }}</button></div>
    <div v-if="tab === 'ringkasan'" class="grid2">
      <div class="card"><dl class="kv"><dt>Alamat</dt><dd>{{ d.school.address || '-' }}</dd><dt>Desa</dt><dd>{{ d.school.village || '-' }}</dd><dt>Kepala sekolah</dt><dd>{{ d.school.principal_name || '-' }}</dd>
        <dt>Guru / murid</dt><dd>{{ d.school.teacher_count ?? '-' }} / {{ d.school.student_count ?? '-' }} <span class="small muted">per {{ tgl(d.school.counts_as_of) }}</span></dd><dt>Sumber</dt><dd>{{ d.school.source || '-' }}</dd>
        <dt>Status</dt><dd><span class="pill" :class="tone(d.school.status)">{{ d.school.status }}</span> <span v-if="d.school.is_demo" class="pill">data demo</span></dd></dl>
        <h3>Langganan</h3><ul class="plain small"><li v-for="m in d.memberships" :key="m.id"><RouterLink :to="'/kontrak/' + m.id">{{ m.number }}</RouterLink> · {{ m.plan }} · <span class="pill" :class="tone(m.status)">{{ label('membership', m.status) }}</span> s.d. {{ tgl(m.period_end) }} <span v-if="m.expiring_soon" class="pill warn">segera berakhir</span> <span v-if="m.institutional" class="pill info">institusi</span></li><li v-if="!d.memberships.length" class="muted">Tidak ada.</li></ul></div>
      <div class="card"><h3>Aktivitas guru</h3><ClassDist :classes="d.activity.classes" /></div>
    </div>
    <div v-else-if="tab === 'guru'">
      <h3>Guru (riwayat penempatan)</h3>
      <table class="tbl"><thead><tr><th>Nama</th><th>Mulai</th><th>Sampai</th><th>Alasan</th></tr></thead><tbody>
        <tr v-for="t in d.teachers" :key="t.id" :class="{ dim: t.valid_to }"><td><RouterLink :to="'/guru/' + t.user_id">{{ t.user?.name }}</RouterLink></td><td class="small">{{ tgl(t.valid_from) }}</td><td class="small">{{ t.valid_to ? tgl(t.valid_to) : 'sekarang' }}</td><td class="small">{{ t.reason }}</td></tr></tbody></table>
      <h3>Peserta workshop</h3>
      <table class="tbl"><tbody><tr v-for="p in d.participants" :key="p.id"><td>{{ p.user?.name }}</td><td class="mono small"><RouterLink :to="'/workshop/' + p.workshop.id">{{ p.workshop.code }}</RouterLink></td><td><span class="pill" :class="tone(p.status)">{{ label('participant', p.status) }}</span></td></tr></tbody></table>
    </div>
    <div v-else-if="tab === 'perangkat'">
      <div class="toolbar"><span class="small muted">Hanya perangkat bertanda IFP terverifikasi yang dihitung sebagai pemanfaatan IFP.</span><span class="grow" /><button v-if="can('master.edit')" class="btn sm" @click="dev = { asset_no: '', brand: '', os: '', year_received: 2026, source: '', is_ifp: true, status: 'aktif', connectivity: 'baik', player_device_code: '' }">+ Perangkat</button></div>
      <table class="tbl"><thead><tr><th>No. aset</th><th>Merek</th><th>IFP</th><th>Status</th><th>Konektivitas</th><th>Player</th><th>Sinkron</th><th></th></tr></thead><tbody>
        <tr v-for="x in d.school.devices" :key="x.id"><td class="mono">{{ x.asset_no }}</td><td>{{ x.brand }}</td><td>{{ x.is_ifp ? 'Ya' : 'Bukan IFP' }}</td><td><span class="pill" :class="tone(x.status)">{{ x.status }}</span></td><td>{{ x.connectivity || '-' }}</td><td class="mono small">{{ x.player?.device_code || '-' }}</td><td class="small">{{ since(x.player?.last_sync_at) }}</td>
          <td class="right nowrap"><button v-if="can('master.edit')" class="btn xs" @click="dev = { ...x, player_device_code: x.player?.device_code || '' }">Ubah</button> <button v-if="can('master.edit') && x.player" class="btn xs" @click="credential(x)">Kredensial Player</button></td></tr>
        <tr v-if="!d.school.devices.length"><td colspan="8" class="muted">Belum ada perangkat.</td></tr></tbody></table>
    </div>
    <div v-else-if="tab === 'lokasi'" class="split">
      <MapView v-if="d.school.lat" :points="[{ ...d.school, kecamatan: d.school.region?.name, color: 'hijau' }]" :center="[Number(d.school.lat), Number(d.school.lng)]" :zoom="15" :maps-key="session.me!.config.maps_key" height="380px" />
      <div v-else class="empty">Sekolah belum memiliki koordinat terverifikasi. Sekolah tidak ditaruh di titik tengah kecamatan.</div>
      <div class="card"><h3>Status lokasi</h3>
        <p><span class="pill" :class="d.school.location_status === 'verified' ? 'ok' : 'warn'">{{ d.school.location_status }}</span> {{ d.school.location_source || '' }} <span v-if="d.school.location_accuracy" class="small muted">± {{ d.school.location_accuracy }} m</span></p>
        <p v-if="d.school.lat" class="mono small">{{ d.school.lat }}, {{ d.school.lng }}</p>
        <div class="row wrap" v-if="can('gis.edit')"><button class="btn sm primary" @click="openLoc">Tetapkan / verifikasi titik</button><button class="btn sm" :disabled="!session.me!.config.geocode_enabled" :title="session.me!.config.geocode_enabled ? '' : 'Isi GOOGLE_MAPS_SERVER_KEY untuk mengaktifkan geocoding'" @click="geocode">Geocode alamat</button><button v-if="d.school.location_status === 'pending'" class="btn sm danger" @click="rejectLoc">Tolak usulan</button></div>
        <p class="hint">Hasil geocoding tidak langsung terverifikasi; petugas tetap meninjau.</p></div>
    </div>
    <div v-else-if="tab === 'riwayat'">
      <h3>Perubahan lokasi</h3><ul class="plain small"><li v-for="h in d.location_history" :key="h.id">{{ tgl(h.created_at, true) }} · {{ h.old_status }} → <b>{{ h.new_status }}</b> · {{ h.source }} · {{ h.reason }} · {{ h.actor?.name }}</li><li v-if="!d.location_history.length" class="muted">-</li></ul>
      <h3>Jejak audit</h3><ul class="plain small"><li v-for="a in d.audit" :key="a.id">{{ tgl(a.occurred_at, true) }} · <b>{{ a.action }}</b> · {{ a.actor?.name || 'sistem' }}</li><li v-if="!d.audit.length" class="muted">-</li></ul>
    </div>
    <Modal v-if="loc" title="Verifikasi lokasi sekolah" wide @close="loc = null">
      <p class="hint">Klik peta untuk memilih titik, atau isi koordinat.</p>
      <MapView :points="loc.lat ? [{ name: d.school.name, lat: Number(loc.lat), lng: Number(loc.lng), color: 'hijau' }] : []" :center="d.school.lat ? [Number(d.school.lat), Number(d.school.lng)] : [d.school.region.center_lat, d.school.region.center_lng]" :zoom="14" pick :maps-key="session.me!.config.maps_key" height="300px" @pick="(p: any) => { loc.lat = p.lat.toFixed(7); loc.lng = p.lng.toFixed(7); }" />
      <div class="fgrid gap-top">
        <label class="field"><span>Lintang</span><input v-model="loc.lat" /></label><label class="field"><span>Bujur</span><input v-model="loc.lng" /></label>
        <label class="field"><span>Sumber</span><select v-model="loc.source"><option>verifikasi lapangan</option><option>usulan sekolah</option><option>geocoding (ditinjau)</option><option>Dapodik</option></select></label>
        <label class="field"><span>Akurasi (m)</span><input v-model="loc.accuracy" /></label>
        <label class="field full"><span>Alasan</span><input v-model="loc.reason" /></label>
      </div>
      <template #foot><button class="btn primary" :disabled="!loc.lat || loc.reason.length < 5" @click="saveLoc">Simpan sebagai terverifikasi</button></template>
    </Modal>
    <Modal v-if="dev" title="Perangkat sekolah" @close="dev = null">
      <div class="fgrid">
        <label class="field"><span>No. aset</span><input v-model="dev.asset_no" /></label><label class="field"><span>Merek</span><input v-model="dev.brand" /></label>
        <label class="field"><span>OS</span><input v-model="dev.os" /></label><label class="field"><span>Tahun diterima</span><input type="number" v-model.number="dev.year_received" /></label>
        <label class="field"><span>Sumber</span><input v-model="dev.source" /></label>
        <label class="field"><span>Status</span><select v-model="dev.status"><option>aktif</option><option>rusak</option><option>hilang</option><option>dihapus</option></select></label>
        <label class="field"><span>Konektivitas</span><select v-model="dev.connectivity"><option value="baik">Baik</option><option value="terbatas">Terbatas</option><option value="tidak_ada">Tidak ada</option></select></label>
        <label class="field"><span>Kode Player</span><input v-model="dev.player_device_code" placeholder="PLY-IFP-0001" /></label>
        <label class="field full"><span class="row"><input type="checkbox" v-model="dev.is_ifp" /> Interactive Flat Panel (IFP)</span></label>
      </div>
      <template #foot><button class="btn primary" @click="saveDev">Simpan</button></template>
    </Modal>
    <Modal v-if="cred" title="Kredensial Player" @close="cred = null">
      <p>Pasang di Pluto Player perangkat <b class="mono">{{ cred.device_code }}</b>. Kredensial ini hanya ditampilkan sekali; kredensial lama tidak berlaku lagi.</p>
      <code style="display:block;word-break:break-all;padding:10px">{{ cred.credential }}</code>
    </Modal>
    <Modal v-if="edit" title="Ubah data sekolah" wide @close="edit = null">
      <div class="fgrid">
        <label class="field"><span>NPSN</span><input v-model="edit.npsn" /></label><label class="field"><span>Nama</span><input v-model="edit.name" /></label>
        <label class="field"><span>Jenjang</span><select v-model="edit.level"><option v-for="(l, k) in session.me!.labels.levels" :key="k" :value="k">{{ l }}</option></select></label>
        <label class="field"><span>Status</span><select v-model="edit.ownership"><option value="negeri">Negeri</option><option value="swasta">Swasta</option></select></label>
        <label class="field full"><span>Alamat</span><input v-model="edit.address" /></label>
        <label class="field"><span>Desa</span><input v-model="edit.village" /></label><label class="field"><span>Kepala sekolah</span><input v-model="edit.principal_name" /></label>
        <label class="field"><span>Jumlah guru</span><input type="number" v-model.number="edit.teacher_count" /></label><label class="field"><span>Jumlah murid</span><input type="number" v-model.number="edit.student_count" /></label>
      </div>
      <template #foot><button class="btn primary" @click="saveSchool">Simpan</button></template>
    </Modal>
  </div>
</template>
