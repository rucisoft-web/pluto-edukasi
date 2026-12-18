<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post, put } from '@/api';
import { tgl, tone, isoDate } from '../../fmt';
import { act } from '../../list';
import Modal from '../../components/Modal.vue';
import Fields from '../../components/Fields.vue';
const rows = ref<any[] | null>(null); const orgs = ref<any[]>([]); const ed = ref<any>(null);
const FIELDS = ['agregat sekolah', 'agregat wilayah', 'nama guru', 'status workshop', 'nilai pre/post', 'aktivitas 30 hari', 'jumlah materi', 'pemanfaatan IFP', 'tindak lanjut'].map((v) => ({ v, l: v }));
async function load() { rows.value = (await get('admin/agreements')).data; }
async function open(a?: any) { if (!orgs.value.length) orgs.value = (await get('admin/gov-organizations')).data; ed.value = reactive(a ? { ...a, effective_from: isoDate(new Date(a.effective_from)), effective_to: a.effective_to ? isoDate(new Date(a.effective_to)) : '' } : { organization_id: null, number: '', purpose: '', allowed_fields: ['agregat sekolah'], retention_months: 24, effective_from: isoDate(new Date()), effective_to: '', status: 'draft' }); }
async function save() { const a = ed.value; if (await act(() => (a.id ? put('admin/agreements/' + a.id, a) : post('admin/agreements', a)), 'Perjanjian disimpan.')) { ed.value = null; load(); } }
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Perjanjian berbagi data</h1><p class="muted">Dasar hukum akses data guru oleh instansi (PKS/MoU): tujuan, kolom yang boleh dibagikan, dan masa retensi.</p></div><button class="btn primary" @click="open()">+ Perjanjian</button></div>
  <table class="tbl"><thead><tr><th>Nomor</th><th>Instansi</th><th>Tujuan</th><th>Data yang dibagikan</th><th>Retensi</th><th>Berlaku</th><th>Status</th><th></th></tr></thead><tbody>
    <tr v-for="a in rows || []" :key="a.id"><td class="mono small">{{ a.number }}</td><td>{{ a.organization?.name }}</td><td class="small">{{ a.purpose }}</td><td class="small">{{ (a.allowed_fields || []).join(', ') }}</td><td>{{ a.retention_months }} bln</td><td class="small">{{ tgl(a.effective_from) }} – {{ tgl(a.effective_to) }}</td><td><span class="pill" :class="tone(a.status)">{{ a.status }}</span></td><td><button class="btn sm ghost" @click="open(a)">Ubah</button></td></tr>
  </tbody></table>
  <Modal v-if="ed" :title="ed.id ? 'Ubah perjanjian' : 'Perjanjian baru'" @close="ed = null">
    <Fields :model="ed" :fields="[{ k: 'organization_id', l: 'Instansi', t: 'select', o: orgs.map((o) => ({ v: o.id, l: o.name })), req: true }, { k: 'number', l: 'Nomor dokumen', half: true }, { k: 'status', l: 'Status', t: 'select', o: ['draft', 'aktif', 'berakhir'].map((v) => ({ v, l: v })), half: true }, { k: 'purpose', l: 'Tujuan', req: true }, { k: 'allowed_fields', l: 'Data yang boleh dibagikan', t: 'multi', o: FIELDS }, { k: 'retention_months', l: 'Retensi (bulan)', t: 'number', half: true }, { k: 'effective_from', l: 'Mulai', t: 'date', half: true }, { k: 'effective_to', l: 'Berakhir', t: 'date', half: true }]" />
    <template #foot><button class="btn" @click="ed = null">Batal</button><button class="btn primary" @click="save">Simpan</button></template>
  </Modal>
</template>
