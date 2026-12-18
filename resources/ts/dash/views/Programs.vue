<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { can } from '../session';
import { tgl, rp, num, tone } from '../fmt';
import { act } from '../list';
import Tbl from '../components/Tbl.vue';
import Modal from '../components/Modal.vue';
import Fields, { type Field } from '../components/Fields.vue';
const rows = ref<any[] | null>(null);
const orgs = ref<any[]>([]);
const regions = ref<any[]>([]);
async function load() { rows.value = (await get('programs')).data; }
onMounted(async () => { load(); if (can('workshop.edit')) { orgs.value = (await get('organizations')).data; regions.value = [...(await get('regions?type=provinsi')).data, ...(await get('regions?type=kabupaten')).data, ...(await get('regions?type=kota')).data]; } });
const form = ref<any>(null);
const fields = (): Field[] => [
  { k: 'code', l: 'Kode program', req: true }, { k: 'name', l: 'Nama program', req: true },
  { k: 'year', l: 'Tahun', t: 'number', req: true }, { k: 'organization_id', l: 'Pemilik (Dinas/Pemda)', t: 'select', req: true, o: orgs.value.filter((o) => !['event_organizer', 'pt_sen'].includes(o.type)).map((o) => ({ v: o.id, l: o.name })) },
  { k: 'sponsor_id', l: 'Sponsor (opsional)', t: 'select', o: orgs.value.filter((o) => o.type === 'sponsor').map((o) => ({ v: o.id, l: o.name })) },
  { k: 'region_id', l: 'Wilayah program', t: 'select', req: true, o: regions.value.map((r) => ({ v: r.id, l: r.name })) },
  { k: 'levels', l: 'Jenjang sasaran', t: 'multi', o: [['sd', 'SD'], ['smp', 'SMP'], ['sma', 'SMA'], ['smk', 'SMK'], ['slb', 'SLB'], ['paud', 'PAUD']].map(([v, l]) => ({ v, l })) },
  { k: 'target_teachers', l: 'Target guru', t: 'number', req: true }, { k: 'target_workshops', l: 'Target workshop', t: 'number', req: true },
  { k: 'budget', l: 'Anggaran (Rp)', t: 'number', req: true }, { k: 'status', l: 'Status', t: 'select', o: [['draft', 'Draft'], ['aktif', 'Aktif'], ['selesai', 'Selesai'], ['batal', 'Batal']].map(([v, l]) => ({ v, l })) },
  { k: 'period_start', l: 'Mulai', t: 'date', req: true }, { k: 'period_end', l: 'Selesai', t: 'date', req: true }, { k: 'description', l: 'Deskripsi', t: 'textarea' },
];
function create() { form.value = { year: new Date().getFullYear(), levels: ['sd', 'smp'], target_teachers: 0, target_workshops: 0, budget: 0, status: 'draft', timezone: 'Asia/Jakarta' }; }
async function save() { if (await act(() => post('programs', form.value), 'Program dibuat.')) { form.value = null; load(); } }
</script>
<template>
  <div class="head"><div><h1>Program</h1><p class="muted">Program pelatihan guru per wilayah dengan target dan anggaran.</p></div><button v-if="can('workshop.edit')" class="btn primary" @click="create">+ Program baru</button></div>
  <Tbl :rows="rows" :cols="[
    { k: 'code', l: 'Kode' }, { k: 'name', l: 'Nama' }, { k: 'region.name', l: 'Wilayah' }, { k: 'owner.name', l: 'Pemilik' },
    { k: 'period', l: 'Periode', f: (r) => tgl(r.period_start) + ' – ' + tgl(r.period_end) }, { k: 'target_teachers', l: 'Target guru', f: (r) => num(r.target_teachers), cls: 'num' },
    { k: 'workshops_count', l: 'Workshop', f: (r) => r.workshops_count + ' / ' + r.target_workshops, cls: 'num' }, { k: 'budget', l: 'Anggaran', f: (r) => rp(r.budget), cls: 'num' }, { k: 'status', l: 'Status' }]">
    <template #c-status="{ r }"><span class="pill" :class="tone(r.status)">{{ r.status }}</span></template>
    <template #c-name="{ r }"><RouterLink :to="'/program/' + r.id">{{ r.name }}</RouterLink></template>
  </Tbl>
  <Modal v-if="form" title="Program baru" wide @close="form = null"><Fields :fields="fields()" :model="form" /><template #foot><button class="btn primary" @click="save">Simpan</button></template></Modal>
</template>
