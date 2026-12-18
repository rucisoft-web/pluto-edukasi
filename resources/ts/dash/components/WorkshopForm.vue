<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { localInput, fromLocal } from '../fmt';
import { act } from '../list';
import Modal from './Modal.vue';
import Fields, { type Field } from './Fields.vue';
const props = defineProps<{ w?: any }>();
const emit = defineEmits<{ (e: 'close'): void; (e: 'saved', w: any): void }>();
const m = ref<any>(props.w ? { ...props.w, start_at: localInput(props.w.start_at), end_at: localInput(props.w.end_at), registration_closes_at: localInput(props.w.registration_closes_at) }
  : { timezone: 'Asia/Jakarta', capacity: 50, jp: 32, method: 'luring', mentoring_months: 3, fee: 0 });
const programs = ref<any[]>([]); const eos = ref<any[]>([]); const kec = ref<any[]>([]); const plans = ref<any[]>([]);
onMounted(async () => {
  [programs.value, eos.value, kec.value, plans.value] = await Promise.all([get('programs').then((r) => r.data), get('organizers').then((r) => r.data), get('regions?type=kecamatan').then((r) => r.data), get('plans').then((r) => r.data)]);
});
const fields = (): Field[] => [
  { k: 'program_id', l: 'Program', t: 'select', req: true, o: programs.value.map((p) => ({ v: p.id, l: p.code + ' · ' + p.name })) },
  { k: 'code', l: 'Kode angkatan', req: true, ph: 'KBB26-32' }, { k: 'name', l: 'Nama angkatan', req: true }, { k: 'batch_no', l: 'Nomor angkatan', t: 'number' },
  { k: 'organizer_id', l: 'Event Organizer', t: 'select', o: eos.value.map((o) => ({ v: o.id, l: o.name })), hint: 'EO dapat melihat rooming list angkatan ini.' },
  { k: 'venue_name', l: 'Lokasi / tempat', ph: 'Hotel / gedung', hint: 'Dipakai untuk cek benturan ruang antarangkatan.' },
  { k: 'region_id', l: 'Kecamatan fokus', t: 'select', o: kec.value.map((r) => ({ v: r.id, l: r.name })) },
  { k: 'method', l: 'Metode', t: 'select', o: [{ v: 'luring', l: 'Luring' }, { v: 'daring', l: 'Daring' }, { v: 'campuran', l: 'Campuran' }] },
  { k: 'start_at', l: 'Mulai (WIB)', t: 'datetime', req: true }, { k: 'end_at', l: 'Selesai (WIB)', t: 'datetime', req: true },
  { k: 'capacity', l: 'Kapasitas', t: 'number', req: true }, { k: 'jp', l: 'Total JP', t: 'number', req: true },
  { k: 'registration_closes_at', l: 'Registrasi ditutup', t: 'datetime' }, { k: 'plan_id', l: 'Paket akses pasca-workshop', t: 'select', o: plans.value.map((p) => ({ v: p.id, l: p.name + ' v' + p.version })) },
  { k: 'mentoring_months', l: 'Pendampingan (bulan)', t: 'number' }, { k: 'fee', l: 'Biaya peserta (Rp)', t: 'number' }, { k: 'notes', l: 'Catatan', t: 'textarea' },
];
async function save() {
  const b = { ...m.value, start_at: fromLocal(m.value.start_at), end_at: fromLocal(m.value.end_at), registration_closes_at: m.value.registration_closes_at ? fromLocal(m.value.registration_closes_at) : null };
  const r: any = await act(() => (props.w ? put('workshops/' + props.w.id, b) : post('workshops', b)), 'Workshop tersimpan.');
  if (r) emit('saved', r);
}
</script>
<template>
  <Modal :title="w ? 'Ubah workshop' : 'Workshop baru'" wide @close="emit('close')"><Fields :fields="fields()" :model="m" /><template #foot><button class="btn primary" @click="save">Simpan</button></template></Modal>
</template>
