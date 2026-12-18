<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post, upload } from '@/api';
import { can, label, session } from '../../session';
import { tone } from '../../fmt';
import { act } from '../../list';
import { promptBox, toast, errMsg } from '../../ui';
import Modal from '../Modal.vue';
const props = defineProps<{ w: any }>();
const emit = defineEmits<{ (e: 'changed'): void }>();
const rows = ref<any[] | null>(null);
const f = reactive({ status: '', q: '' });
const edit = can('participant.edit');
async function load() { rows.value = (await get(`workshops/${props.w.id}/participants?status=${f.status}&q=${encodeURIComponent(f.q)}`)).data; }
onMounted(load);
async function verify(p: any) { if (await act(() => post(`workshops/${props.w.id}/participants/${p.id}/verify`), 'Peserta diverifikasi.')) { load(); emit('changed'); } }
async function setStatus(p: any, status: string) {
  const reason = await promptBox(status === 'rejected' ? 'Tolak pendaftaran' : 'Batalkan peserta', p.user.name + '. Kuota dilepas dan daftar tunggu dinaikkan otomatis.', 'Alasan…', 'Simpan');
  if (reason && (await act(() => post(`workshops/${props.w.id}/participants/${p.id}/status`, { status, reason }), 'Status diperbarui.'))) { load(); emit('changed'); }
}
const mv = ref<any>(null); const targets = ref<any[]>([]);
async function openMove(p: any) { targets.value = (await get(`workshops?program_id=${props.w.program_id}&status=registrasi`)).data.filter((x: any) => x.id !== props.w.id); mv.value = { p, target_id: null, reason: '' }; }
async function move() { if (await act(() => post(`workshops/${props.w.id}/participants/${mv.value.p.id}/move`, { target_id: mv.value.target_id, reason: mv.value.reason }), 'Peserta dipindahkan.')) { mv.value = null; load(); emit('changed'); } }
const add = ref<any>(null);
async function addOne() { if (await act(() => post(`workshops/${props.w.id}/participants`, add.value), 'Peserta ditambahkan.')) { add.value = null; load(); emit('changed'); } }
const imp = ref<any>(null); let impFile: File | null = null;
async function sendImport(commit: boolean) {
  const fd = new FormData(); fd.append('file', impFile!); if (commit) fd.append('commit', '1');
  try { const r: any = await upload(`workshops/${props.w.id}/participants/import`, fd); imp.value = { rows: r.rows, committed: commit }; if (commit) { load(); emit('changed'); } } catch (er) { toast(errMsg(er), 'err'); }
}
function doImport(e: Event) { impFile = (e.target as HTMLInputElement).files?.[0] || null; if (impFile) sendImport(false); }
</script>
<template>
  <div>
    <div class="toolbar">
      <select v-model="f.status" @change="load"><option value="">Semua status</option><option v-for="(l, k) in session.me!.labels.participant" :key="k" :value="k">{{ l }}</option></select>
      <input v-model="f.q" placeholder="Cari nama/email" @input="load" />
      <span class="grow" />
      <a v-if="can('participant.export')" class="btn sm" :href="`/api/workshops/${w.id}/participants/export`">⬇ Ekspor</a>
      <label v-if="edit" class="btn sm">⬆ Impor XLSX/CSV<input type="file" accept=".xlsx,.csv" hidden @change="doImport" /></label>
      <button v-if="edit" class="btn sm" @click="add = { email: '', name: '', npsn: '', position: 'Guru', grade_subject: '' }">+ Peserta</button>
      <span class="small muted">Tautan registrasi publik ada di tab Ringkasan.</span>
    </div>
    <Modal v-if="imp" :title="imp.committed ? 'Hasil impor' : 'Pratinjau impor'" wide @close="imp = null">
      <p class="hint">Kolom: email, nama, npsn, jabatan, kelas_mapel. Baris gagal tidak diimpor.</p>
      <table class="tbl"><tbody><tr v-for="r in imp.rows" :key="r.row"><td class="small">Baris {{ r.row }}</td><td class="small">{{ r.email }}</td><td><span class="pill" :class="r.result.startsWith('gagal') ? 'err' : 'ok'">{{ r.result }}</span></td></tr></tbody></table>
      <template #foot><button v-if="!imp.committed" class="btn primary" @click="sendImport(true)">Impor {{ imp.rows.filter((r: any) => !r.result.startsWith('gagal')).length }} baris</button></template>
    </Modal>
    <table class="tbl"><thead><tr><th>Nama</th><th>Sekolah</th><th>Status</th><th>Sumber</th><th>Sertifikat</th><th></th></tr></thead><tbody>
      <tr v-if="rows === null"><td colspan="6" class="muted">Memuat…</td></tr>
      <tr v-for="p in rows || []" :key="p.id"><td>{{ p.user.name }}<div class="small muted">{{ p.user.email }}<template v-if="!p.user.email_verified_at"> · email belum terverifikasi</template></div></td>
        <td class="small">{{ p.school?.name || '-' }}<div class="muted">{{ p.school?.npsn }}<span v-if="p.school && p.school.status !== 'terverifikasi'" class="pill warn">sekolah belum terverifikasi</span></div></td>
        <td><span class="pill" :class="tone(p.status)">{{ label('participant', p.status) }}<template v-if="p.waitlist_no"> #{{ p.waitlist_no }}</template></span><div v-if="p.status_reason" class="small muted">{{ p.status_reason }}</div></td>
        <td class="small">{{ p.source }}</td>
        <td class="small mono">{{ p.certificate ? p.certificate.serial + (p.certificate.revoked_at ? ' (dicabut)' : '') : '-' }}</td>
        <td class="right nowrap" v-if="edit">
          <button v-if="['pending','verified'].includes(p.status)" class="btn xs primary" @click="verify(p)">Verifikasi</button>
          <button v-if="['pending','verified','confirmed','waitlisted'].includes(p.status)" class="btn xs" @click="openMove(p)">Pindah</button>
          <button v-if="p.status === 'pending'" class="btn xs danger" @click="setStatus(p, 'rejected')">Tolak</button>
          <button v-if="['verified','confirmed','waitlisted'].includes(p.status)" class="btn xs danger" @click="setStatus(p, 'cancelled')">Batal</button>
        </td><td v-else></td>
      </tr>
    </tbody></table>
    <Modal v-if="mv" :title="'Pindah angkatan · ' + mv.p.user.name" @close="mv = null">
      <label class="field"><span>Angkatan tujuan (status registrasi)</span><select v-model="mv.target_id"><option v-for="t in targets" :key="t.id" :value="t.id">{{ t.code }} · {{ t.seated }}/{{ t.capacity }}</option></select></label>
      <label class="field"><span>Alasan</span><input v-model="mv.reason" /></label>
      <template #foot><button class="btn primary" :disabled="!mv.target_id || mv.reason.length < 5" @click="move">Pindahkan</button></template>
    </Modal>
    <Modal v-if="add" title="Tambah peserta" @close="add = null">
      <div class="fgrid">
        <label class="field"><span>Nama</span><input v-model="add.name" /></label><label class="field"><span>Email</span><input v-model="add.email" type="email" /></label>
        <label class="field"><span>NPSN sekolah</span><input v-model="add.npsn" /></label><label class="field"><span>Jabatan</span><input v-model="add.position" /></label>
        <label class="field full"><span>Kelas/mapel</span><input v-model="add.grade_subject" /></label>
      </div>
      <p class="hint">Email yang sudah terdaftar akan ditautkan ke akun yang ada (satu UUID lintas Pluto).</p>
      <template #foot><button class="btn primary" @click="addOne">Tambah</button></template>
    </Modal>
  </div>
</template>
