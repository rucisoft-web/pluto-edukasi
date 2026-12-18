<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post } from '@/api';
import { can, session } from '../session';
import { tone } from '../fmt';
import { useList, act } from '../list';
import Tbl from '../components/Tbl.vue';
import Pager from '../components/Pager.vue';
import Modal from '../components/Modal.vue';
import Fields, { type Field } from '../components/Fields.vue';
import ImportBox from '../components/ImportBox.vue';
const router = useRouter();
const L = useList('schools', { q: '', level: '', location_status: '', region_id: '' });
const kec = ref<any[]>([]);
onMounted(async () => { L.load(1); kec.value = (await get('regions?type=kecamatan')).data; });
const imp = ref(false); const form = ref<any>(null);
const fields = (): Field[] => [{ k: 'npsn', l: 'NPSN', req: true }, { k: 'name', l: 'Nama sekolah', req: true },
  { k: 'level', l: 'Jenjang', t: 'select', req: true, o: Object.entries(session.me!.labels.levels).map(([v, l]) => ({ v, l })) }, { k: 'ownership', l: 'Status', t: 'select', o: [{ v: 'negeri', l: 'Negeri' }, { v: 'swasta', l: 'Swasta' }] },
  { k: 'region_id', l: 'Kecamatan', t: 'select', req: true, o: kec.value.map((r) => ({ v: r.id, l: r.name })) }, { k: 'village', l: 'Desa/kelurahan' }, { k: 'address', l: 'Alamat', t: 'textarea' },
  { k: 'principal_name', l: 'Kepala sekolah' }, { k: 'phone', l: 'Telepon' }, { k: 'teacher_count', l: 'Jumlah guru', t: 'number' }, { k: 'student_count', l: 'Jumlah murid', t: 'number' },
  { k: 'counts_as_of', l: 'Tanggal data', t: 'date' }, { k: 'source', l: 'Sumber data' }];
async function save() { const r: any = await act(() => post('schools', form.value), 'Sekolah ditambahkan.'); if (r) router.push('/sekolah/' + (r.id || r.school?.id)); }
const locLabel: Record<string, string> = { verified: 'terverifikasi', pending: 'menunggu verifikasi', none: 'belum dipetakan', rejected: 'ditolak' };
</script>
<template>
  <div class="head"><div><h1>Sekolah</h1><p class="muted">Data induk sekolah berbasis NPSN. Satu NPSN satu sekolah.</p></div>
    <div class="row" v-if="can('master.edit')"><a class="btn sm" href="/api/schools/template">⬇ Template impor</a><button class="btn sm" @click="imp = true">⬆ Impor</button><button class="btn sm primary" @click="form = { ownership: 'negeri', level: 'sd' }">+ Sekolah</button></div></div>
  <div class="toolbar">
    <input v-model="L.f.q" placeholder="Cari nama / NPSN" @input="L.search" />
    <select v-model="L.f.region_id" @change="L.load(1)"><option value="">Semua kecamatan</option><option v-for="r in kec" :key="r.id" :value="r.id">{{ r.name }}</option></select>
    <select v-model="L.f.level" @change="L.load(1)"><option value="">Semua jenjang</option><option v-for="(l, k) in session.me!.labels.levels" :key="k" :value="k">{{ l }}</option></select>
    <select v-model="L.f.location_status" @change="L.load(1)"><option value="">Semua status lokasi</option><option v-for="(l, k) in locLabel" :key="k" :value="k">{{ l }}</option></select>
  </div>
  <Tbl :rows="L.rows.value" :cols="[{ k: 'npsn', l: 'NPSN' }, { k: 'name', l: 'Sekolah' }, { k: 'level', l: 'Jenjang', f: (r) => r.level.toUpperCase() }, { k: 'region.name', l: 'Kecamatan' },
    { k: 'ifp_count', l: 'IFP', cls: 'num' }, { k: 'location_status', l: 'Lokasi' }, { k: 'status', l: 'Status' }]">
    <template #c-name="{ r }"><RouterLink :to="'/sekolah/' + r.id">{{ r.name }}</RouterLink><span v-if="r.is_demo" class="pill" style="margin-left:4px">demo</span></template>
    <template #c-location_status="{ r }"><span class="pill" :class="r.location_status === 'verified' ? 'ok' : r.location_status === 'pending' ? 'warn' : 'err'">{{ locLabel[r.location_status] }}</span></template>
    <template #c-status="{ r }"><span class="pill" :class="tone(r.status)">{{ r.status }}</span></template>
  </Tbl>
  <Pager :meta="L.meta.value" @go="L.load" />
  <ImportBox v-if="imp" url="schools/import" title="Impor sekolah" overwrite hint="Kolom: npsn, nama, jenjang, status, kode_kecamatan, alamat, desa, telepon, email, kepala_sekolah, jumlah_guru, jumlah_murid, tanggal_data, sumber. Duplikat NPSN dalam berkas ditolak; data terverifikasi tidak ditimpa tanpa izin." @close="imp = false" @done="imp = false; L.load(1)" />
  <Modal v-if="form" title="Sekolah baru" wide @close="form = null"><Fields :fields="fields()" :model="form" /><template #foot><button class="btn primary" @click="save">Simpan</button></template></Modal>
</template>
