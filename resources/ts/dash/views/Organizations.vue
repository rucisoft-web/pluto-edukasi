<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { can } from '../session';
import { tone } from '../fmt';
import { act } from '../list';
import Tbl from '../components/Tbl.vue';
import Modal from '../components/Modal.vue';
const TYPES: Record<string, string> = { pt_sen: 'PT SEN', dinas_provinsi: 'Dinas Pendidikan Provinsi', cabang_dinas: 'Cabang Dinas', dinas_kabkota: 'Dinas Pendidikan Kab/Kota', pemda: 'Pemerintah Daerah', kkg: 'KKG', mgmp: 'MGMP', event_organizer: 'Event Organizer', sponsor: 'Sponsor/CSR', sekolah: 'Sekolah', lainnya: 'Lainnya' };
const rows = ref<any[] | null>(null);
async function load() { rows.value = (await get('organizations')).data; }
onMounted(load);
const f = ref<any>(null);
async function save() { if (await act(() => (f.value.id ? put('organizations/' + f.value.id, f.value) : post('organizations', f.value)), 'Organisasi tersimpan.')) { f.value = null; load(); } }
</script>
<template>
  <div class="head"><div><h1>Organisasi</h1><p class="muted">Dinas, pemda, Event Organizer, sponsor, dan mitra lain.</p></div><button v-if="can('master.edit')" class="btn primary" @click="f = { type: 'event_organizer', status: 'aktif' }">+ Organisasi</button></div>
  <Tbl :rows="rows" :cols="[{ k: 'name', l: 'Nama' }, { k: 'type', l: 'Jenis', f: (r) => TYPES[r.type] || r.type }, { k: 'region.name', l: 'Wilayah' }, { k: 'contact', l: 'Kontak', f: (r) => [r.contact_name, r.contact_phone, r.contact_email].filter(Boolean).join(' · ') || '-' }, { k: 'status', l: 'Status' }]">
    <template #c-status="{ r }"><span class="pill" :class="tone(r.status)">{{ r.status }}</span></template>
    <template #actions="{ r }"><button v-if="can('master.edit')" class="btn xs" @click="f = { ...r }">Ubah</button></template>
  </Tbl>
  <Modal v-if="f" title="Organisasi" @close="f = null">
    <div class="fgrid">
      <label class="field full"><span>Nama</span><input v-model="f.name" /></label>
      <label class="field"><span>Jenis</span><select v-model="f.type"><option v-for="(l, k) in TYPES" :key="k" :value="k">{{ l }}</option></select></label>
      <label class="field"><span>Status</span><select v-model="f.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label>
      <label class="field full"><span>Alamat</span><input v-model="f.address" /></label>
      <label class="field"><span>Nama kontak</span><input v-model="f.contact_name" /></label><label class="field"><span>Telepon</span><input v-model="f.contact_phone" /></label>
      <label class="field full"><span>Email</span><input v-model="f.contact_email" type="email" /></label>
    </div>
    <template #foot><button class="btn primary" @click="save">Simpan</button></template>
  </Modal>
</template>
