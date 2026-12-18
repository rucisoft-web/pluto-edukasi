<script setup lang="ts">
import { onMounted, ref, nextTick } from 'vue';
import QRCode from 'qrcode';
import { get, post, put, del } from '@/api';
import { can } from '../../session';
import { tgl, jam, localInput, fromLocal } from '../../fmt';
import { act } from '../../list';
import { confirmBox } from '../../ui';
import Modal from '../Modal.vue';
const props = defineProps<{ w: any }>();
const d = ref<any>(null); const ins = ref<any[]>([]);
const edit = can('workshop.edit');
async function load() { d.value = await get(`workshops/${props.w.id}/sessions`); }
onMounted(async () => { load(); if (edit) ins.value = (await get('instructors')).data; });
const f = ref<any>(null);
function open(s?: any) { f.value = s ? { ...s, starts_at: localInput(s.starts_at), ends_at: localInput(s.ends_at) } : { title: '', starts_at: localInput(props.w.start_at), ends_at: localInput(props.w.start_at), jp: 4, instructor_id: null, room: '' }; }
async function save() {
  const b = { ...f.value, starts_at: fromLocal(f.value.starts_at), ends_at: fromLocal(f.value.ends_at) };
  if (await act(() => (f.value.id ? put(`workshops/${props.w.id}/sessions/${f.value.id}`, b) : post(`workshops/${props.w.id}/sessions`, b)), 'Sesi tersimpan.')) { f.value = null; load(); }
}
async function remove(s: any) { if (await confirmBox('Hapus sesi?', s.title, 'Hapus', true)) { if (await act(() => del(`workshops/${props.w.id}/sessions/${s.id}`), 'Sesi dihapus.')) load(); } }
const qr = ref<any>(null); const cv = ref<HTMLCanvasElement>();
async function showQr(s: any) {
  const r: any = await act(() => get(`workshops/${props.w.id}/sessions/${s.id}/qr`));
  if (!r) return;
  qr.value = { ...r, title: s.title };
  await nextTick();
  QRCode.toCanvas(cv.value!, r.url, { width: 320, margin: 1 });
}
</script>
<template>
  <div v-if="d">
    <div class="toolbar"><span>Total JP terjadwal: <b>{{ d.jp_total }}</b> dari target <b>{{ d.jp_target }}</b> <span v-if="d.jp_total !== d.jp_target" class="pill warn">belum sesuai</span></span><span class="grow" /><button v-if="edit" class="btn sm" @click="open()">+ Sesi</button></div>
    <table class="tbl"><thead><tr><th>Sesi</th><th>Waktu (WIB)</th><th class="num">JP</th><th>Narasumber</th><th>Ruang</th><th></th></tr></thead><tbody>
      <tr v-for="s in d.data" :key="s.id"><td>{{ s.title }}</td><td class="small">{{ tgl(s.starts_at) }} {{ jam(s.starts_at) }}–{{ jam(s.ends_at) }}</td><td class="num">{{ s.jp }}</td><td class="small">{{ s.instructor?.name || '-' }}</td><td class="small">{{ s.room || '-' }}</td>
        <td class="right nowrap"><button v-if="edit" class="btn xs" @click="showQr(s)">QR hadir</button> <button v-if="edit" class="btn xs" @click="open(s)">Ubah</button> <button v-if="edit" class="btn xs danger" @click="remove(s)">Hapus</button></td></tr>
      <tr v-if="!d.data.length"><td colspan="6" class="muted">Belum ada sesi.</td></tr>
    </tbody></table>
    <Modal v-if="f" :title="f.id ? 'Ubah sesi' : 'Sesi baru'" @close="f = null">
      <div class="fgrid">
        <label class="field full"><span>Judul</span><input v-model="f.title" /></label>
        <label class="field"><span>Mulai</span><input type="datetime-local" v-model="f.starts_at" /></label>
        <label class="field"><span>Selesai</span><input type="datetime-local" v-model="f.ends_at" /></label>
        <label class="field"><span>JP</span><input type="number" v-model.number="f.jp" /></label>
        <label class="field"><span>Ruang</span><input v-model="f.room" /></label>
        <label class="field full"><span>Narasumber</span><select v-model="f.instructor_id"><option :value="null">—</option><option v-for="i in ins" :key="i.id" :value="i.id">{{ i.name }}</option></select></label>
      </div>
      <p class="hint">Sistem menolak benturan ruang di lokasi yang sama dan jadwal narasumber yang bertabrakan.</p>
      <template #foot><button class="btn primary" @click="save">Simpan</button></template>
    </Modal>
    <Modal v-if="qr" :title="'QR kehadiran · ' + qr.title" @close="qr = null">
      <div class="qrbox"><canvas ref="cv" /><p class="small">Peserta memindai QR ini dengan ponsel (sudah masuk ke Portal Guru). Berlaku sampai <b>{{ jam(qr.expires_at) }}</b> WIB; pemindaian ulang tidak menggandakan kehadiran.</p><code class="small" style="word-break:break-all">{{ qr.url }}</code></div>
    </Modal>
  </div>
</template>
