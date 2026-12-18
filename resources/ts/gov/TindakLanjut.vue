<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { tgl, isoDate } from '../dash/fmt';
import { act } from '../dash/list';
import Tugas from '../dash/views/Tugas.vue';
import Modal from '../dash/components/Modal.vue';
import Fields from '../dash/components/Fields.vue';
const alerts = ref<any[]>([]); const k = ref(0); const fu = ref<any>(null); const people = ref<any[]>([]);
async function load() { alerts.value = (await get('gov/follow-ups?per_page=1')).alerts; }
async function from(a: any) { people.value = (await get('gov/assignees?school_id=' + a.school_id)).data; const due = new Date(); due.setDate(due.getDate() + 14); fu.value = reactive({ alert_id: a.id, title: `${a.rule_label}: ${a.object_name || a.school}`, assigned_to: null, due_at: isoDate(due), priority: 'sedang' }); }
async function save() { if (await act(() => post('gov/follow-ups', fu.value), 'Tindak lanjut ditugaskan.')) { fu.value = null; k.value++; load(); } }
onMounted(load);
</script>
<template>
  <Tugas :key="k" gov />
  <div class="card gap-top"><h3>Alert yang dapat ditindaklanjuti ({{ alerts.length }})</h3>
    <table class="tbl"><tr v-for="a in alerts" :key="a.id"><td>{{ a.rule_label }}</td><td>{{ a.object_name }}</td><td class="small">{{ a.school }}</td><td class="small">{{ tgl(a.created_at) }}</td><td class="right"><button class="btn sm primary" @click="from(a)">Tugaskan</button></td></tr><tr v-if="!alerts.length"><td class="muted">Tidak ada alert tervalidasi dalam scope Anda.</td></tr></table></div>
  <Modal v-if="fu" title="Tugaskan tindak lanjut" @close="fu = null">
    <Fields :model="fu" :fields="[{ k: 'title', l: 'Judul', req: true }, { k: 'assigned_to', l: 'Ditugaskan ke', t: 'select', o: people.map((p) => ({ v: p.id, l: p.name + ' · ' + p.label })) }, { k: 'due_at', l: 'Tenggat', t: 'date', half: true }, { k: 'priority', l: 'Prioritas', t: 'select', o: ['tinggi', 'sedang', 'rendah'].map((v) => ({ v, l: v })), half: true }]" />
    <template #foot><button class="btn" @click="fu = null">Batal</button><button class="btn primary" :disabled="!fu.assigned_to" @click="save">Simpan</button></template>
  </Modal>
</template>
