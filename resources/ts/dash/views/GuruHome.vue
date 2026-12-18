<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { label, session } from '../session';
import { tgl, jam, tone, since } from '../fmt';
import { act } from '../list';
import Modal from '../components/Modal.vue';
const d = ref<any>(null);
const name = (session.me!.user.name || '').split(',')[0];
async function load() { d.value = await get('teacher/home'); }
onMounted(load);
const survey = ref<any>(null);
const sv = reactive<any>({ overall: 5, material: 5, instructor: 5, venue: 5, obstacles: '', suggestion: '' });
async function sendSurvey() { if (await act(() => post(`teacher/participations/${survey.value.id}/survey`, sv), 'Terima kasih, survei tersimpan.')) { survey.value = null; load(); } }
const task = ref<any>(null);
const tk = reactive<any>({ content_uuid: '', title: '' });
async function sendTask() { if (await act(() => post(`teacher/participations/${task.value.id}/task`, tk), 'Tugas praktik terkirim untuk direview.')) { task.value = null; load(); } }
</script>
<template>
  <div v-if="d">
    <div class="head"><div><h1>Halo, {{ name }}</h1><p class="muted">{{ d.school?.name || 'Sekolah belum tercatat' }} <span v-if="d.school">· NPSN {{ d.school.npsn }}</span></p></div></div>
    <div class="grid2">
      <div class="card">
        <h3>Akses layanan Pluto</h3>
        <p v-if="d.access.active"><span class="pill ok">Aktif</span> sampai <b>{{ tgl(d.access.expires_on) }}</b> <span v-if="d.access.expiring_soon" class="pill warn">segera berakhir</span></p>
        <p v-else><span class="pill err">Tidak aktif</span> Hubungi admin sekolah atau Dinas untuk perpanjangan.</p>
        <div class="chips"><span v-for="f in d.access.features" :key="f" class="pill info">{{ f }}</span></div>
        <p class="hint">Materi buatan Anda tetap dapat diekspor meskipun akses berakhir. <a href="/api/teacher/contents/export">Unduh daftar materi saya</a></p>
        <div class="row wrap"><a class="btn sm" :href="d.links.studio" target="_blank">Buka Pluto Studio</a><a class="btn sm" :href="d.links.kelas" target="_blank">Pluto Kelas</a><a class="btn sm" :href="d.links.marketplace" target="_blank">Marketplace</a></div>
      </div>
      <div class="card">
        <h3>Aktivitas 30 hari</h3>
        <p v-if="d.activity"><span class="pill" :class="tone(d.activity.class)">{{ label('activity', d.activity.class) }}</span> {{ d.activity.days }} hari aktif · terakhir {{ d.activity.last_active ? tgl(d.activity.last_active) : '-' }}</p>
        <h3>Materi terbaru</h3>
        <ul class="plain small"><li v-for="c in d.contents.slice(0, 6)" :key="c.id">{{ c.title }} <span class="pill" :class="tone(c.status)">{{ c.status }}</span> <span class="muted">· {{ since(c.source_created_at) }}</span></li><li v-if="!d.contents.length" class="muted">Belum ada materi.</li></ul>
      </div>
    </div>
    <h2>Workshop saya</h2>
    <div v-if="!d.workshops.length" class="empty">Anda belum terdaftar pada workshop.</div>
    <div v-for="p in d.workshops" :key="p.id" class="card">
      <div class="row between wrap">
        <div><b>{{ p.workshop.name }}</b><div class="small muted">{{ p.workshop.code }} · {{ tgl(p.workshop.start_at) }}–{{ tgl(p.workshop.end_at) }} · {{ p.workshop.jp }} JP · {{ p.workshop.venue || '-' }}</div></div>
        <span class="pill" :class="tone(p.status)">{{ label('participant', p.status) }}<template v-if="p.waitlist_no"> #{{ p.waitlist_no }}</template></span>
      </div>
      <p v-if="p.status_reason" class="small muted">{{ p.status_reason }}</p>
      <div v-if="p.sessions.length" class="gap-top">
        <table class="tbl"><thead><tr><th>Sesi</th><th>Waktu</th><th>JP</th><th>Kehadiran</th></tr></thead><tbody>
          <tr v-for="s in p.sessions" :key="s.id"><td>{{ s.title }}</td><td class="small">{{ tgl(s.starts_at) }} {{ jam(s.starts_at) }}–{{ jam(s.ends_at) }}</td><td>{{ s.jp }}</td><td><span v-if="s.attended" class="pill" :class="tone(s.attended)">{{ s.attended }}</span><span v-else class="muted small">-</span></td></tr>
        </tbody></table>
      </div>
      <div v-if="p.eval" class="gap-top">
        <h3>Syarat kelulusan</h3>
        <ul class="plain small"><li v-for="c in p.eval.checks" :key="c.key">{{ c.ok ? '✅' : '⬜' }} {{ c.label }} — <b>{{ c.value }}</b></li></ul>
        <p v-if="p.eval.gain !== null" class="small">Peningkatan nilai pre→post: <b>{{ p.eval.gain }}</b> poin</p>
      </div>
      <div v-if="p.tasks.length" class="small gap-top"><b>Tugas praktik:</b> <span v-for="t in p.tasks" :key="t.id" class="pill" :class="tone(t.status)" style="margin-right:4px">{{ t.title }} · {{ t.status }}<template v-if="t.score"> ({{ t.score }})</template></span></div>
      <div class="row wrap gap-top">
        <a v-if="p.certificate && !p.certificate.revoked" class="btn primary sm" :href="'/api/certificates/' + p.certificate.id + '/pdf'" target="_blank">⬇ Sertifikat {{ p.certificate.serial }}</a>
        <span v-if="p.certificate?.revoked" class="pill err">Sertifikat dicabut</span>
        <button v-if="['confirmed','attended','completed'].includes(p.status) && ['berlangsung','selesai','dievaluasi'].includes(p.workshop.status) && !p.survey_done" class="btn sm" @click="survey = p">Isi survei kepuasan</button>
        <button v-if="['confirmed','attended'].includes(p.status) && ['berlangsung','selesai'].includes(p.workshop.status)" class="btn sm" @click="task = p; tk.content_uuid = ''; tk.title = ''">Kirim tugas praktik</button>
      </div>
    </div>
    <Modal v-if="survey" title="Survei kepuasan workshop" @close="survey = null">
      <div class="fgrid">
        <label v-for="k in ['overall','material','instructor','venue']" :key="k" class="field"><span>{{ { overall: 'Keseluruhan', material: 'Materi', instructor: 'Narasumber', venue: 'Tempat & logistik' }[k] }}</span><select v-model.number="sv[k]"><option v-for="n in [5,4,3,2,1]" :key="n" :value="n">{{ n }}</option></select></label>
        <label class="field full"><span>Kendala</span><textarea v-model="sv.obstacles" rows="2" /></label>
        <label class="field full"><span>Saran</span><textarea v-model="sv.suggestion" rows="2" /></label>
      </div>
      <template #foot><button class="btn primary" @click="sendSurvey">Kirim</button></template>
    </Modal>
    <Modal v-if="task" title="Kirim tugas praktik" @close="task = null">
      <p class="hint">Salin ID materi dari Pluto Studio (menu Bagikan → ID materi). Satu materi hanya dihitung sekali.</p>
      <label class="field"><span>ID materi Studio</span><input v-model="tk.content_uuid" placeholder="mis. 3f2a…" /></label>
      <label class="field"><span>Judul</span><input v-model="tk.title" /></label>
      <template #foot><button class="btn primary" :disabled="!tk.content_uuid || !tk.title" @click="sendTask">Kirim</button></template>
    </Modal>
  </div>
  <div v-else class="center-fill muted">Memuat…</div>
</template>
