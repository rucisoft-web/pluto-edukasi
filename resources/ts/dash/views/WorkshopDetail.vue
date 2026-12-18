<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post, put } from '@/api';
import { can, label } from '../session';
import { tgl, jam, tone } from '../fmt';
import { act } from '../list';
import { confirmBox, promptBox, toast } from '../ui';
import Modal from '../components/Modal.vue';
import WorkshopForm from '../components/WorkshopForm.vue';
import Sessions from '../components/ws/Sessions.vue';
import Participants from '../components/ws/Participants.vue';
import Attendance from '../components/ws/Attendance.vue';
import Results from '../components/ws/Results.vue';
import Costs from '../components/ws/Costs.vue';
import RoomingPanel from '../components/RoomingPanel.vue';
const route = useRoute(); const router = useRouter();
const id = Number(route.params.id);
const d = ref<any>(null);
const tab = ref(String(route.query.tab || 'ringkasan'));
async function load() { d.value = await get('workshops/' + id); }
onMounted(load);
function go(t: string) { tab.value = t; router.replace({ query: { tab: t } }); }
const FLOW = ['draft', 'diajukan', 'disetujui', 'registrasi', 'berlangsung', 'selesai', 'dievaluasi'];
async function transition(to: string) {
  let reason: string | null = null;
  if (to === 'batal') { reason = await promptBox('Batalkan workshop', 'Peserta akan diberi tahu. Tindakan ini tidak dapat dibatalkan.', 'Alasan pembatalan…', 'Batalkan'); if (!reason) return; }
  else if (!(await confirmBox('Ubah status', `${label('workshop', d.value.workshop.status)} → ${label('workshop', to)}`))) return;
  if (await act(() => post(`workshops/${id}/status`, { to, reason }), 'Status workshop diperbarui.')) load();
}
async function reconcile() {
  const r: any = await act(() => post(`workshops/${id}/reconcile`));
  if (!r) return;
  if (r.ok === false) toast('Belum dapat direkonsiliasi: ' + r.issues.join(' '), 'err'); else { toast('Rekonsiliasi selesai.'); load(); }
}
const edit = ref(false);
const pol = ref<any>(null);
async function savePolicy() { if (await act(() => put(`workshops/${id}/policy`, pol.value), 'Kebijakan kelulusan tersimpan.')) { pol.value = null; load(); } }
const sv = ref<any>(null);
async function loadSurveys() { sv.value = await get(`workshops/${id}/surveys`); }
function copy(t: string) { navigator.clipboard?.writeText(t); toast('Tautan disalin.'); }
</script>
<template>
  <div v-if="d">
    <RouterLink to="/workshop" class="back">‹ Workshop</RouterLink>
    <div class="head">
      <div><h1>{{ d.workshop.name }}</h1><p class="muted"><span class="mono">{{ d.workshop.code }}</span> · {{ d.workshop.program?.name }} · {{ tgl(d.workshop.start_at) }} {{ jam(d.workshop.start_at) }} – {{ tgl(d.workshop.end_at) }} {{ jam(d.workshop.end_at) }} WIB</p></div>
      <div class="row wrap">
        <span class="pill" :class="tone(d.workshop.status)">{{ label('workshop', d.workshop.status) }}</span>
        <template v-if="can('workshop.edit')">
          <button v-for="n in d.next" :key="n" class="btn sm primary" @click="transition(n)">→ {{ label('workshop', n) }}</button>
          <button v-if="d.workshop.status === 'berlangsung' || d.workshop.status === 'selesai'" class="btn sm" @click="reconcile">Rekonsiliasi</button>
          <button v-if="!['selesai','dievaluasi','batal'].includes(d.workshop.status)" class="btn sm" @click="edit = true">Ubah</button>
          <button v-if="d.cancellable" class="btn sm danger" @click="transition('batal')">Batalkan</button>
        </template>
      </div>
    </div>
    <div class="steps"><span v-for="s in FLOW" :key="s" :class="{ done: FLOW.indexOf(s) < FLOW.indexOf(d.workshop.status), now: s === d.workshop.status }">{{ label('workshop', s) }}</span></div>
    <div class="tabs">
      <button v-for="[k, l] in [['ringkasan','Ringkasan'],['sesi','Sesi & QR'],['peserta','Peserta'],['kehadiran','Kehadiran'],['penilaian','Penilaian & sertifikat'],['rooming','Rooming'],['biaya','Biaya'],['survei','Survei']]" :key="k" :class="{ on: tab === k }" @click="go(k); k === 'survei' && loadSurveys()">{{ l }}</button>
    </div>
    <template v-if="tab === 'ringkasan'">
      <div class="grid2">
        <div class="card"><h3>Detail</h3><dl class="kv">
          <dt>Event Organizer</dt><dd>{{ d.workshop.organizer?.name || '-' }}</dd><dt>Lokasi</dt><dd>{{ d.workshop.venue_name || '-' }}</dd>
          <dt>Kecamatan fokus</dt><dd>{{ d.workshop.region?.name || '-' }}</dd><dt>Metode</dt><dd>{{ d.workshop.method }}</dd>
          <dt>Kapasitas</dt><dd>{{ d.workshop.capacity }}</dd><dt>JP</dt><dd>{{ d.workshop.jp }} (terjadwal {{ d.jp_scheduled }})</dd>
          <dt>Registrasi ditutup</dt><dd>{{ tgl(d.workshop.registration_closes_at, true) }}</dd><dt>Paket akses</dt><dd>{{ d.workshop.plan?.name || '-' }}</dd>
          <dt>Pendampingan</dt><dd>{{ d.workshop.mentoring_months }} bulan</dd>
        </dl></div>
        <div class="card"><h3>Peserta</h3>
          <div class="chips"><span v-for="(n, k) in d.counts" :key="k" class="pill" :class="tone(String(k))">{{ label('participant', String(k)) }}: {{ n }}</span></div>
          <h3>Tautan registrasi publik</h3>
          <div class="row"><input :value="d.registration_url" readonly /><button class="btn sm" @click="copy(d.registration_url)">Salin</button></div>
          <p class="hint">Peserta memilih sekolah dari NPSN, verifikasi email dengan OTP, dan kuota dikunci saat terverifikasi.</p>
          <h3>Kebijakan kelulusan <span v-if="d.workshop.policy_locked_at" class="pill">terkunci</span></h3>
          <p class="small">Kehadiran ≥ {{ d.policy.attendance_pct }}% · post ≥ {{ d.policy.post_min }} · {{ d.policy.min_tasks }} materi<template v-if="d.policy.microteaching"> · microteaching ≥ {{ d.policy.microteaching_min }}</template></p>
          <button v-if="can('workshop.edit')" class="btn sm" @click="pol = { ...d.policy, approval_ref: '' }">Ubah kebijakan</button>
        </div>
      </div>
      <div v-if="d.reports" class="card"><div class="row between wrap"><h3 style="margin:0">Laporan kegiatan di situs</h3>
          <RouterLink v-if="can('cms.edit')" :to="'/cms/tulisan/baru?kind=berita&workshop=' + id" class="btn sm primary">+ Tulis laporan & unggah foto</RouterLink></div>
        <p v-if="!d.reports.length" class="small muted">Belum ada laporan. Laporan berisi ringkasan, capaian, dan foto kegiatan, lalu tampil di halaman Laporan kegiatan situs publik.</p>
        <ul v-else class="plain small"><li v-for="r in d.reports" :key="r.id"><RouterLink :to="'/cms/tulisan/' + r.id"><b>{{ r.title }}</b></RouterLink> · {{ r.photos }} foto ·
          <span class="pill" :class="tone(r.live ? 'aktif' : r.status === 'terbit' ? 'menunggu' : 'draft')">{{ r.live ? 'terbit' : r.status === 'terbit' ? 'terjadwal' : 'draf' }}</span>
          <a v-if="r.live" :href="r.public_url" target="_blank"> lihat ↗</a></li></ul>
      </div>
      <div class="card"><h3>Riwayat status</h3><ul class="plain small"><li v-for="l in d.logs" :key="l.id">{{ tgl(l.created_at, true) }} · {{ l.from ? label('workshop', l.from) + ' → ' : '' }}<b>{{ label('workshop', l.to) }}</b> · {{ l.actor?.name || 'sistem' }}<span v-if="l.reason" class="muted"> · {{ l.reason }}</span></li></ul></div>
    </template>
    <Sessions v-else-if="tab === 'sesi'" :w="d.workshop" />
    <Participants v-else-if="tab === 'peserta'" :w="d.workshop" @changed="load" />
    <Attendance v-else-if="tab === 'kehadiran'" :w="d.workshop" />
    <Results v-else-if="tab === 'penilaian'" :w="d.workshop" />
    <RoomingPanel v-else-if="tab === 'rooming'" :id="id" />
    <Costs v-else-if="tab === 'biaya'" :w="d.workshop" />
    <div v-else-if="tab === 'survei'">
      <div v-if="sv"><div class="stat-row"><div class="stat"><b>{{ sv.count }} / {{ sv.respondents_of }}</b><span>Responden</span></div><div v-for="(v, k) in sv.avg" :key="k" class="stat"><b>{{ v }}</b><span>{{ { overall: 'Keseluruhan', material: 'Materi', instructor: 'Narasumber', venue: 'Tempat & logistik' }[k] }}</span></div></div>
        <h3>Kendala yang disampaikan</h3><ul class="small"><li v-for="(o, i) in sv.obstacles" :key="i">{{ o }}</li><li v-if="!sv.obstacles.length" class="muted">-</li></ul></div>
    </div>
    <WorkshopForm v-if="edit" :w="d.workshop" @close="edit = false" @saved="edit = false; load()" />
    <Modal v-if="pol" title="Kebijakan kelulusan" @close="pol = null">
      <div class="fgrid">
        <label class="field"><span>Kehadiran minimum (% JP)</span><input type="number" v-model.number="pol.attendance_pct" /></label>
        <label class="field"><span>Post-test minimum</span><input type="number" v-model.number="pol.post_min" /></label>
        <label class="field"><span>Materi lulus minimum</span><input type="number" v-model.number="pol.min_tasks" /></label>
        <label class="field"><span>Microteaching minimum</span><input type="number" v-model.number="pol.microteaching_min" /></label>
        <label class="field"><span class="row"><input type="checkbox" v-model="pol.microteaching" /> Wajib microteaching</span></label>
        <label class="field"><span>No. persetujuan (wajib bila sudah terkunci)</span><input v-model="pol.approval_ref" /></label>
      </div>
      <template #foot><button class="btn primary" @click="savePolicy">Simpan</button></template>
    </Modal>
  </div>
  <div v-else class="center-fill muted">Memuat…</div>
</template>
