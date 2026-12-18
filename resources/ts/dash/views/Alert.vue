<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { can, label, session } from '../session';
import { tgl, isoDate } from '../fmt';
import { act, useList } from '../list';
import { promptBox, confirmBox } from '../ui';
import Pager from '../components/Pager.vue';
import Modal from '../components/Modal.vue';
import Fields from '../components/Fields.vue';
const L = useList('alerts', { status: 'baru,perlu_evaluasi', rule: '' });
const ed = () => can('crm.edit');
const det = (d: any) => Object.entries(d || {}).map(([k, v]) => `${k.replace(/_/g, ' ')}: ${v}`).join(' · ');
async function validate(a: any, valid: boolean) {
  const note = await promptBox(valid ? 'Validasi alert' : 'Abaikan alert', `${label('rules', a.rule)} · ${a.object_name}`, valid ? 'Catatan validasi, mis. dikonfirmasi via telepon' : 'Alasan, mis. guru cuti melahirkan');
  if (note && (await act(() => post(`alerts/${a.id}/validate`, { valid, note }), valid ? 'Alert divalidasi.' : 'Alert diabaikan.'))) L.load();
}
async function evaluate() { if (await confirmBox('Jalankan evaluasi alert', 'Aturan alert dievaluasi ulang sekarang. Alert yang sama tidak digandakan (deduplikasi per objek dan periode).')) { const r: any = await act(() => post('alerts/evaluate', {})); if (r) { (await import('../ui')).toast(`Evaluasi selesai: ${r.created ?? 0} alert baru.`); L.load(1); } } }
const tk = ref<any>(null); const people = ref<any[]>([]);
async function task(a: any) {
  people.value = (await get('assignees' + (a.school_id ? '?school_id=' + a.school_id : ''))).data;
  const due = new Date(); due.setDate(due.getDate() + 7);
  tk.value = reactive({ alert_id: a.id, school_id: a.school_id, title: `${label('rules', a.rule)}: ${a.object_name}`, category: 'pendampingan', assigned_to: null, due_at: isoDate(due), priority: a.level > 1 ? 'tinggi' : 'sedang' });
}
async function saveTask() { if (await act(() => post('tasks', tk.value), 'Tugas tindak lanjut dibuat.')) { tk.value = null; L.load(); } }
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Alert</h1><p class="muted">Alert dibangkitkan otomatis dari aturan (dapat diatur di Pengaturan). Validasi sebelum ditindaklanjuti; alert yang tidak ditangani naik level setelah batas hari eskalasi.</p></div><button v-if="ed()" class="btn" @click="evaluate">↻ Evaluasi sekarang</button></div>
  <div class="chips"><button class="pill" :class="{ ok: !L.f.rule }" @click="L.f.rule = ''; L.load(1)">Semua</button><button v-for="(n, r) in L.extra.value.rules" :key="r" class="pill" :class="{ ok: L.f.rule === r }" @click="L.f.rule = r; L.load(1)">{{ label('rules', String(r)) }} · {{ n }}</button></div>
  <div class="toolbar"><select v-model="L.f.status" @change="L.load(1)"><option value="baru,perlu_evaluasi">Perlu ditangani</option><option value="divalidasi">Divalidasi</option><option value="ditugaskan">Ditugaskan</option><option value="diabaikan">Diabaikan</option><option value="selesai">Selesai</option></select></div>
  <table class="tbl"><thead><tr><th>Aturan</th><th>Objek</th><th>Sekolah</th><th>Rincian</th><th>Level</th><th>Status</th><th>Dibuat</th><th></th></tr></thead><tbody>
    <tr v-if="L.rows.value && !L.rows.value.length"><td colspan="8" class="muted">Tidak ada alert pada filter ini.</td></tr>
    <tr v-for="a in L.rows.value || []" :key="a.id"><td>{{ label('rules', a.rule) }}</td><td>{{ a.object_name }}<div class="small muted">{{ a.object_type }}</div></td><td class="small"><RouterLink v-if="a.school" :to="'/sekolah/' + a.school.id">{{ a.school.name }}</RouterLink></td><td class="small">{{ det(a.details) }}</td><td><span class="pill" :class="a.level > 1 ? 'bad' : 'warn'">L{{ a.level }}</span></td><td class="small">{{ a.status }}<div v-if="a.validation_note" class="muted">{{ a.validation_note }}</div></td><td class="small">{{ tgl(a.created_at) }}</td>
      <td class="nowrap right"><template v-if="ed()"><template v-if="['baru', 'perlu_evaluasi'].includes(a.status)"><button class="btn sm" @click="validate(a, true)">Valid</button> <button class="btn sm ghost" @click="validate(a, false)">Abaikan</button></template> <button v-if="['baru', 'perlu_evaluasi', 'divalidasi'].includes(a.status)" class="btn sm primary" @click="task(a)">Buat tugas</button></template></td></tr>
  </tbody></table>
  <Pager :meta="L.meta.value" @go="L.load" />
  <Modal v-if="tk" title="Tugas tindak lanjut" @close="tk = null">
    <Fields :model="tk" :fields="[{ k: 'title', l: 'Judul', req: true }, { k: 'category', l: 'Kategori', t: 'select', o: ['pendampingan', 'teknis', 'akses', 'administrasi'].map((v) => ({ v, l: v })), half: true }, { k: 'priority', l: 'Prioritas', t: 'select', o: ['tinggi', 'sedang', 'rendah'].map((v) => ({ v, l: v })), half: true }, { k: 'assigned_to', l: 'Penanggung jawab', t: 'select', o: people.map((p) => ({ v: p.id, l: p.name + ' · ' + p.label })), half: true }, { k: 'due_at', l: 'Tenggat', t: 'date', half: true }]" />
    <template #foot><button class="btn" @click="tk = null">Batal</button><button class="btn primary" :disabled="!tk.title" @click="saveTask">Buat tugas</button></template>
  </Modal>
</template>
