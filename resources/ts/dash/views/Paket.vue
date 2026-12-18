<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { can } from '../session';
import { rp, tgl, isoDate } from '../fmt';
import { act } from '../list';
import Modal from '../components/Modal.vue';
import Fields from '../components/Fields.vue';
const rows = ref<any[] | null>(null);
const edit = ref<any>(null);
const TYPES = [{ v: 'free', l: 'Gratis' }, { v: 'trial', l: 'Trial' }, { v: 'workshop', l: 'Akses pasca-workshop' }, { v: 'individual', l: 'Individu' }, { v: 'school', l: 'Institusi sekolah' }, { v: 'government', l: 'Program pemerintah' }, { v: 'sponsored', l: 'Sponsor/CSR' }];
const FEAT = ['studio', 'ai_assistant', 'kelas', 'marketplace', 'player_offline', 'sertifikat', 'dukungan_prioritas'].map((v) => ({ v, l: v }));
async function load() { rows.value = (await get('plans')).data; }
function open(p?: any) { edit.value = reactive(p ? { ...p, effective_from: isoDate(new Date()) } : { code: '', name: '', type: 'individual', price: 0, duration_months: 12, ai_quota: 50, features: ['studio'], default_seats: 1, effective_from: isoDate(new Date()), notes: '' }); }
async function save() { const p = edit.value; if (await act(() => post('plans' + (p.id ? '/' + p.id : ''), p), p.id ? 'Versi baru paket disimpan; kontrak lama tetap memakai versi sebelumnya.' : 'Paket dibuat.')) { edit.value = null; load(); } }
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Paket layanan</h1><p class="muted">Perubahan harga atau fitur membuat versi baru. Kontrak yang sudah berjalan tetap memakai versi paket saat kontrak dibuat.</p></div><button v-if="can('membership.edit')" class="btn primary" @click="open()">+ Paket baru</button></div>
  <table class="tbl"><thead><tr><th>Kode</th><th>Nama</th><th>Jenis</th><th class="num">Harga / seat / bulan</th><th class="num">Durasi</th><th class="num">Seat bawaan</th><th>Fitur</th><th>Berlaku</th><th></th></tr></thead><tbody>
    <tr v-for="p in rows || []" :key="p.id" :class="{ dim: !p.active }"><td class="mono">{{ p.code }} <span class="small muted">v{{ p.version }}</span></td><td>{{ p.name }}</td><td>{{ TYPES.find((t) => t.v === p.type)?.l || p.type }}</td><td class="num">{{ rp(p.price) }}</td><td class="num">{{ p.duration_months }} bln</td><td class="num">{{ p.default_seats }}</td><td class="small">{{ (p.features || []).join(', ') }}</td><td class="small">{{ tgl(p.effective_from) }}{{ p.effective_to ? ' – ' + tgl(p.effective_to) : '' }}</td>
      <td class="right"><button v-if="can('membership.edit') && p.active" class="btn sm ghost" @click="open(p)">Ubah (versi baru)</button></td></tr>
  </tbody></table>
  <Modal v-if="edit" :title="edit.id ? 'Versi baru: ' + edit.name : 'Paket baru'" @close="edit = null">
    <Fields :model="edit" :fields="[{ k: 'code', l: 'Kode', req: true, half: true }, { k: 'name', l: 'Nama', req: true, half: true }, { k: 'type', l: 'Jenis', t: 'select', o: TYPES, half: true }, { k: 'price', l: 'Harga per seat per bulan (Rp)', t: 'number', half: true }, { k: 'duration_months', l: 'Durasi (bulan)', t: 'number', half: true }, { k: 'default_seats', l: 'Seat bawaan', t: 'number', half: true }, { k: 'ai_quota', l: 'Kuota AI / bulan', t: 'number', half: true }, { k: 'effective_from', l: 'Berlaku mulai', t: 'date', half: true }, { k: 'features', l: 'Fitur', t: 'multi', o: FEAT }, { k: 'notes', l: 'Catatan', t: 'textarea' }]" />
    <template #foot><button class="btn" @click="edit = null">Batal</button><button class="btn primary" @click="save">Simpan</button></template>
  </Modal>
</template>
