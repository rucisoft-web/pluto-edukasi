<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { tgl } from '../fmt';
import { act } from '../list';
import Modal from '../components/Modal.vue';
const req = ref<any[] | null>(null); const conf = ref<any[] | null>(null); const ws = ref<any[]>([]);
async function load() {
  [req.value, conf.value, ws.value] = await Promise.all([get('school-requests').then((r) => r.data), get('identity-conflicts').then((r) => r.data), get('workshops').then((r) => r.data.filter((w: any) => w.pending > 0))]);
}
onMounted(load);
const h = ref<any>(null);
async function handle() { if (await act(() => post('school-requests/' + h.value.id, h.value), 'Pengajuan sekolah diproses.')) { h.value = null; load(); } }
const c = ref<any>(null);
async function resolve() { if (await act(() => post('identity-conflicts/' + c.value.id, c.value), 'Konflik identitas diselesaikan.')) { c.value = null; load(); } }
</script>
<template>
  <div class="head"><div><h1>Antrean verifikasi</h1><p class="muted">Sekolah baru dari registrasi, konflik identitas, dan peserta yang menunggu verifikasi.</p></div></div>
  <h2>Peserta menunggu verifikasi</h2>
  <table class="tbl"><tbody><tr v-for="w in ws" :key="w.id"><td class="mono">{{ w.code }}</td><td>{{ w.name }}</td><td><span class="pill warn">{{ w.pending }} menunggu</span></td><td class="right"><RouterLink class="btn sm" :to="`/workshop/${w.id}?tab=peserta`">Buka</RouterLink></td></tr>
    <tr v-if="!ws.length"><td class="muted">Tidak ada.</td></tr></tbody></table>
  <h2>Pengajuan sekolah baru</h2>
  <table class="tbl"><thead><tr><th>Sekolah</th><th>NPSN</th><th>Kecamatan</th><th>Pengaju</th><th>Tanggal</th><th></th></tr></thead><tbody>
    <tr v-for="r in req || []" :key="r.id"><td>{{ r.name }}<div class="small muted">{{ r.address }}</div></td><td class="mono">{{ r.npsn || '-' }}</td><td>{{ r.region?.name || '-' }}</td><td class="small">{{ r.requester?.name }}</td><td class="small">{{ tgl(r.created_at) }}</td>
      <td class="right"><button class="btn sm" @click="h = { id: r.id, name: r.name, action: 'create', npsn: r.npsn, source: 'Dapodik', school_id: null, notes: '' }">Proses</button></td></tr>
    <tr v-if="req && !req.length"><td colspan="6" class="muted">Tidak ada pengajuan.</td></tr></tbody></table>
  <h2>Konflik identitas</h2>
  <table class="tbl"><thead><tr><th>Akun</th><th>Kandidat sama</th><th>Alasan</th><th></th></tr></thead><tbody>
    <tr v-for="r in conf || []" :key="r.id"><td>{{ r.user?.name }}<div class="small muted">{{ r.user?.email }}</div></td><td>{{ r.candidate?.name }}<div class="small muted">{{ r.candidate?.email }}</div></td><td class="small">{{ r.reason }}</td>
      <td class="right"><button v-if="r.status === 'menunggu'" class="btn sm" @click="c = { id: r.id, resolution: 'berbeda', notes: '' }">Selesaikan</button><span v-else class="pill ok">{{ r.status }}</span></td></tr>
    <tr v-if="conf && !conf.length"><td colspan="4" class="muted">Tidak ada konflik.</td></tr></tbody></table>
  <Modal v-if="h" :title="'Pengajuan · ' + h.name" @close="h = null">
    <label class="field"><span>Tindakan</span><select v-model="h.action"><option value="create">Buat sekolah baru (NPSN tervalidasi)</option><option value="link">Tautkan ke sekolah yang sudah ada</option><option value="reject">Tolak</option></select></label>
    <label v-if="h.action === 'create'" class="field"><span>NPSN (8 karakter)</span><input v-model="h.npsn" /></label>
    <label v-if="h.action === 'create'" class="field"><span>Sumber validasi</span><input v-model="h.source" /></label>
    <label v-if="h.action === 'link'" class="field"><span>ID sekolah</span><input type="number" v-model.number="h.school_id" /></label>
    <label class="field"><span>Catatan</span><input v-model="h.notes" /></label>
    <p class="hint">Peserta yang menunggu sekolah ini otomatis dapat diverifikasi setelah sekolah dibuat/ditautkan.</p>
    <template #foot><button class="btn primary" @click="handle">Simpan</button></template>
  </Modal>
  <Modal v-if="c" title="Selesaikan konflik identitas" @close="c = null">
    <label class="field"><span>Hasil pemeriksaan</span><select v-model="c.resolution"><option value="berbeda">Orang berbeda (akun tetap terpisah)</option><option value="sama_orang">Orang yang sama (tandai untuk penggabungan manual)</option></select></label>
    <label class="field"><span>Catatan pemeriksaan</span><textarea v-model="c.notes" rows="2" /></label>
    <p class="hint">Akun tidak pernah digabung otomatis berdasarkan nomor telepon atau nama.</p>
    <template #foot><button class="btn primary" :disabled="c.notes.length < 5" @click="resolve">Simpan</button></template>
  </Modal>
</template>
