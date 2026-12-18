<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { label, session } from '../session';
import { tgl, tone } from '../fmt';
import { act } from '../list';
import Modal from '../components/Modal.vue';
const props = defineProps<{ gov?: boolean }>();
const base = props.gov ? 'gov/follow-ups' : 'tasks';
const FLOW: Record<string, string[]> = { open: ['assigned', 'closed'], assigned: ['in_progress', 'closed'], in_progress: ['resolved'], resolved: ['closed', 'reopened'], closed: ['reopened'], reopened: ['assigned', 'in_progress'] };
const COLS = ['open', 'assigned', 'in_progress', 'resolved', 'closed'];
const rows = ref<any[] | null>(null); const mine = ref(false);
const by = computed(() => { const o: Record<string, any[]> = {}; for (const c of COLS) o[c] = []; for (const t of rows.value || []) (o[t.status === 'reopened' ? 'assigned' : t.status] ||= []).push(t); return o; });
async function load() { rows.value = (await get(base + '?per_page=200' + (mine.value ? '&mine=1' : ''))).data; }
const det = ref<any>(null); const mv = ref<any>(null); const people = ref<any[]>([]);
async function open(t: any) { det.value = props.gov ? t : await get('tasks/' + t.id); }
async function move(t: any, to: string) { if (to === 'assigned' || to === 'reopened') people.value = (await get((props.gov ? 'gov/assignees' : 'assignees') + (t.school_id ? '?school_id=' + t.school_id : ''))).data; mv.value = reactive({ t, to, note: '', evidence: t.evidence || '', result: t.result || '', assigned_to: t.assigned_to }); }
async function saveMove() {
  const m = mv.value; const body: any = { to: m.to, note: m.note };
  if (m.to === 'resolved') { body.evidence = m.evidence; body.result = m.result; }
  if (!props.gov && m.to === 'assigned') body.assigned_to = m.assigned_to;
  if (await act(() => post(`${base}/${m.t.id}/move`, body), 'Status tugas diperbarui.')) { mv.value = null; det.value = null; load(); }
}
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>{{ gov ? 'Tindak lanjut' : 'Tugas tindak lanjut' }}</h1><p class="muted">Alur: terbuka → ditugaskan → dikerjakan → terselesaikan (dengan bukti dan hasil) → ditutup. Setiap perpindahan tercatat.</p></div><label v-if="!gov" class="row small"><input type="checkbox" v-model="mine" @change="load" /> Hanya tugas saya</label></div>
  <div class="board">
    <div v-for="c in COLS" :key="c" class="col"><h4>{{ label('task', c) }} <span class="cnt">{{ by[c].length }}</span></h4>
      <div v-for="t in by[c]" :key="t.id" class="card task" @click="open(t)">
        <b>{{ t.title }}</b><div class="small muted">{{ t.school?.name }}</div>
        <div class="row small gap-top"><span class="pill" :class="t.priority === 'tinggi' ? 'bad' : t.priority === 'sedang' ? 'warn' : 'muted'">{{ t.priority }}</span><span>{{ t.assignee?.name || 'belum ditugaskan' }}</span></div>
        <div class="small" :class="t.due_at && new Date(t.due_at) < new Date() && !['resolved', 'closed'].includes(t.status) ? 'bad-text' : 'muted'">Tenggat {{ tgl(t.due_at) }}<span v-if="t.status === 'reopened'"> · dibuka kembali</span></div>
      </div>
    </div>
  </div>
  <Modal v-if="det" :title="det.title" wide @close="det = null">
    <dl class="dl"><dt>Status</dt><dd><span class="pill" :class="tone(det.status)">{{ label('task', det.status) }}</span></dd><dt>Sekolah</dt><dd>{{ det.school?.name || '-' }}</dd><dt>Kategori</dt><dd>{{ det.category }}</dd><dt>Penanggung jawab</dt><dd>{{ det.assignee?.name || '-' }}</dd><dt>Tenggat</dt><dd>{{ tgl(det.due_at) }}</dd><dt>Alert asal</dt><dd>{{ det.alert ? label('rules', det.alert.rule) : '-' }}</dd><dt>Bukti</dt><dd>{{ det.evidence || '-' }}</dd><dt>Hasil</dt><dd>{{ det.result || '-' }}</dd></dl>
    <div v-if="det.logs" class="gap-top"><h4>Riwayat</h4><table class="tbl"><tr v-for="l in det.logs" :key="l.id"><td class="small">{{ tgl(l.created_at, true) }}</td><td class="small">{{ l.from ? label('task', l.from) + ' → ' : '' }}{{ label('task', l.to) }}</td><td class="small">{{ l.note }}</td><td class="small">{{ l.actor?.name }}</td></tr></table></div>
    <template #foot><button v-for="to in FLOW[det.status] || []" :key="to" class="btn" :class="to === 'resolved' ? 'primary' : ''" @click="move(det, to)">→ {{ label('task', to) }}</button></template>
  </Modal>
  <Modal v-if="mv" :title="'Ubah ke: ' + label('task', mv.to)" @close="mv = null">
    <label v-if="!gov && mv.to === 'assigned'" class="field"><span>Penanggung jawab</span><select v-model="mv.assigned_to"><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }} · {{ p.label }}</option></select></label>
    <template v-if="mv.to === 'resolved'"><label class="field"><span>Bukti tindak lanjut *</span><textarea v-model="mv.evidence" rows="2" placeholder="mis. foto kunjungan, notulen, tangkapan layar" /></label><label class="field"><span>Hasil *</span><textarea v-model="mv.result" rows="2" /></label></template>
    <label class="field"><span>Catatan</span><textarea v-model="mv.note" rows="2" /></label>
    <template #foot><button class="btn" @click="mv = null">Batal</button><button class="btn primary" :disabled="mv.to === 'resolved' && (!mv.evidence || !mv.result)" @click="saveMove">Simpan</button></template>
  </Modal>
</template>
