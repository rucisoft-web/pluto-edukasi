<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { can } from '../../session';
import { tone } from '../../fmt';
import { act } from '../../list';
import { promptBox, toast } from '../../ui';
import Modal from '../Modal.vue';
const props = defineProps<{ w: any }>();
const d = ref<any>(null);
const edit = can('participant.edit');
async function load() { d.value = await get(`workshops/${props.w.id}/results`); }
onMounted(load);
const score = (r: any, t: string) => { const a = r.assessments.filter((x: any) => x.type === t); return a.length ? Math.max(...a.map((x: any) => Number(x.score))) : null; };
const eligibleIds = computed(() => (d.value?.rows || []).filter((r: any) => r.eval.eligible && !r.certificate).map((r: any) => r.id));
const asf = ref<any>(null);
async function saveAs() { if (await act(() => post(`workshops/${props.w.id}/assessments`, asf.value), 'Nilai tersimpan.')) { asf.value = null; load(); } }
const rv = ref<any>(null);
async function review() { if (await act(() => post(`workshops/${props.w.id}/tasks/${rv.value.id}/review`, { status: rv.value.status, notes: rv.value.notes, rubric: rv.value.rubric }), 'Review tersimpan.')) { rv.value = null; load(); } }
async function issue(ids: number[]) {
  const r: any = await act(() => post(`workshops/${props.w.id}/certificates`, { participant_ids: ids }));
  if (r) { const ok = r.results.filter((x: any) => x.ok).length; toast(`${ok} sertifikat terbit` + (ok < r.results.length ? `, ${r.results.length - ok} belum memenuhi syarat` : '')); load(); }
}
async function revoke(c: any) { const reason = await promptBox('Cabut sertifikat', c.serial + '. Halaman verifikasi publik akan menampilkan status dicabut.'); if (reason && (await act(() => post(`certificates/${c.id}/revoke`, { reason }), 'Sertifikat dicabut.'))) load(); }
</script>
<template>
  <div v-if="d">
    <div class="notice small">Kebijakan kelulusan: kehadiran ≥ {{ d.policy.attendance_pct }}% JP · post-test ≥ {{ d.policy.post_min }} · {{ d.policy.min_tasks }} materi berbeda lulus review<template v-if="d.policy.microteaching"> · microteaching ≥ {{ d.policy.microteaching_min }}</template>. Peningkatan nilai hanya dihitung bila pre dan post memakai versi soal yang sama.</div>
    <div class="toolbar"><span>{{ eligibleIds.length }} peserta memenuhi syarat dan belum bersertifikat</span><button v-if="edit && eligibleIds.length" class="btn sm primary" @click="issue(eligibleIds)">Terbitkan {{ eligibleIds.length }} sertifikat</button></div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Peserta</th><th class="num">Pre</th><th class="num">Post</th><th class="num">Micro</th><th>Tugas praktik</th><th>Syarat</th><th>Sertifikat</th><th></th></tr></thead><tbody>
      <tr v-for="r in d.rows" :key="r.id"><td>{{ r.name }}<div class="small muted">{{ r.school }}</div></td>
        <td class="num">{{ score(r, 'pre') ?? '-' }}</td><td class="num">{{ score(r, 'post') ?? '-' }}</td><td class="num">{{ score(r, 'microteaching') ?? '-' }}</td>
        <td class="small"><span v-for="t in r.tasks" :key="t.id" class="pill" :class="tone(t.status)" style="margin:1px;cursor:pointer" @click="edit && (rv = { id: t.id, title: t.title, status: t.status === 'lulus' ? 'lulus' : 'revisi', notes: t.notes || '', rubric: { tujuan: 3, interaktivitas: 3, asesmen: 3, kejelasan: 3, ...(t.rubric_scores || {}) } })">{{ t.title.slice(0, 22) }} · {{ t.status }}</span><span v-if="!r.tasks.length" class="muted">-</span></td>
        <td class="small"><span v-for="c in r.eval.checks" :key="c.key" :title="c.label + ': ' + c.value">{{ c.ok ? '✅' : '⬜' }}</span></td>
        <td class="small mono">{{ r.certificate ? r.certificate.serial : '-' }}<span v-if="r.certificate?.revoked_at" class="pill err">dicabut</span></td>
        <td class="right nowrap" v-if="edit">
          <button class="btn xs" @click="asf = { participant_id: r.id, name: r.name, type: 'post', score: '', form_version: 'v1' }">Nilai</button>
          <button v-if="r.eval.eligible && !r.certificate" class="btn xs primary" @click="issue([r.id])">Terbitkan</button>
          <button v-if="r.certificate && !r.certificate.revoked_at" class="btn xs danger" @click="revoke(r.certificate)">Cabut</button>
        </td><td v-else></td></tr>
    </tbody></table></div>
    <Modal v-if="asf" :title="'Input nilai · ' + asf.name" @close="asf = null">
      <div class="fgrid">
        <label class="field"><span>Jenis</span><select v-model="asf.type"><option value="pre">Pre-test</option><option value="post">Post-test</option><option value="microteaching">Microteaching</option></select></label>
        <label class="field"><span>Nilai (0–100)</span><input type="number" v-model="asf.score" /></label>
        <label class="field"><span>Versi soal</span><input v-model="asf.form_version" /></label>
      </div>
      <p class="hint">Nilai baru disimpan sebagai percobaan berikutnya; riwayat tidak ditimpa.</p>
      <template #foot><button class="btn primary" @click="saveAs">Simpan</button></template>
    </Modal>
    <Modal v-if="rv" :title="'Review tugas · ' + rv.title" @close="rv = null">
      <div class="fgrid"><label v-for="(v, k) in rv.rubric" :key="k" class="field"><span>{{ k }} (1–4)</span><select v-model.number="rv.rubric[k]"><option v-for="n in [1,2,3,4]" :key="n" :value="n">{{ n }}</option></select></label></div>
      <label class="field"><span>Keputusan</span><select v-model="rv.status"><option value="lulus">Lulus</option><option value="revisi">Perlu revisi</option><option value="tidak_lulus">Tidak lulus</option></select></label>
      <label class="field"><span>Catatan untuk guru</span><textarea v-model="rv.notes" rows="3" /></label>
      <template #foot><button class="btn primary" @click="review">Simpan review</button></template>
    </Modal>
  </div>
</template>
