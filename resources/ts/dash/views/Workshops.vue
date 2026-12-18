<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get } from '@/api';
import { can, label, session } from '../session';
import { tgl, tone, qs } from '../fmt';
import Tbl from '../components/Tbl.vue';
import WorkshopForm from '../components/WorkshopForm.vue';
const router = useRouter();
const rows = ref<any[] | null>(null);
const f = ref<any>({ status: '', program_id: '', month: '' });
const programs = ref<any[]>([]);
async function load() { rows.value = null; rows.value = (await get('workshops' + qs(f.value))).data; }
onMounted(async () => { load(); programs.value = (await get('programs')).data; });
const form = ref(false);
</script>
<template>
  <div class="head"><div><h1>Workshop</h1><p class="muted">Angkatan pelatihan, kuota, sesi, dan status.</p></div><button v-if="can('workshop.edit')" class="btn primary" @click="form = true">+ Workshop baru</button></div>
  <div class="toolbar">
    <select v-model="f.program_id" @change="load"><option value="">Semua program</option><option v-for="p in programs" :key="p.id" :value="p.id">{{ p.code }}</option></select>
    <select v-model="f.status" @change="load"><option value="">Semua status</option><option v-for="(l, k) in session.me!.labels.workshop" :key="k" :value="k">{{ l }}</option></select>
    <input type="month" v-model="f.month" @change="load" />
  </div>
  <Tbl :rows="rows" :cols="[{ k: 'code', l: 'Kode' }, { k: 'name', l: 'Angkatan' }, { k: 'organizer.name', l: 'EO' }, { k: 'venue_name', l: 'Lokasi' }, { k: 'start_at', l: 'Tanggal', f: (r) => tgl(r.start_at) + ' – ' + tgl(r.end_at) },
    { k: 'status', l: 'Status' }, { k: 'seated', l: 'Kuota', cls: 'num' }]">
    <template #c-code="{ r }"><RouterLink class="mono" :to="'/workshop/' + r.id">{{ r.code }}</RouterLink></template>
    <template #c-status="{ r }"><span class="pill" :class="tone(r.status)">{{ label('workshop', r.status) }}</span></template>
    <template #c-seated="{ r }">{{ r.seated }}/{{ r.capacity }}<span v-if="r.waitlisted" class="small muted"> +{{ r.waitlisted }} tunggu</span><span v-if="r.pending" class="pill warn" style="margin-left:4px">{{ r.pending }} verifikasi</span></template>
  </Tbl>
  <WorkshopForm v-if="form" @close="form = false" @saved="(w: any) => router.push('/workshop/' + (w.workshop?.id || w.id))" />
</template>
