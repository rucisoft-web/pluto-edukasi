<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { can } from '../../session';
import { jam, tgl } from '../../fmt';
import { act } from '../../list';
import Modal from '../Modal.vue';
const props = defineProps<{ w: any }>();
const d = ref<any>(null);
async function load() { d.value = await get(`workshops/${props.w.id}/attendance`); }
onMounted(load);
const fix = ref<any>(null);
function open(r: any, s: any) { if (!can('participant.edit')) return; fix.value = { participant_id: r.id, session_id: s.id, name: r.name, title: s.title, status: r.cells[s.id]?.status || 'hadir', reason: '' }; }
async function save() { if (await act(() => post(`workshops/${props.w.id}/attendance`, fix.value), 'Kehadiran dikoreksi dan tercatat di audit.')) { fix.value = null; load(); } }
const short: Record<string, string> = { hadir: '✓', izin: 'I', sakit: 'S', tidak_hadir: '✗' };
</script>
<template>
  <div v-if="d">
    <p class="hint">Klik sel untuk koreksi manual (wajib alasan). Persentase dihitung dari JP sesi yang dihadiri, bukan jumlah sesi.</p>
    <div class="tbl-wrap"><table class="tbl att"><thead><tr><th>Peserta</th><th v-for="s in d.sessions" :key="s.id" class="small" :title="s.title">{{ tgl(s.starts_at) }}<br>{{ jam(s.starts_at) }} · {{ s.jp }} JP</th><th class="num">JP</th><th class="num">%</th></tr></thead><tbody>
      <tr v-for="r in d.rows" :key="r.id"><td>{{ r.name }}<div class="small muted">{{ r.school }}</div></td>
        <td v-for="s in d.sessions" :key="s.id" class="cell" :class="r.cells[s.id]?.status === 'hadir' ? 'hadir' : r.cells[s.id] ? 'tidak' : ''" style="cursor:pointer" :title="r.cells[s.id]?.reason || r.cells[s.id]?.method || ''" @click="open(r, s)">{{ r.cells[s.id] ? short[r.cells[s.id].status] : '·' }}<sup v-if="r.cells[s.id]?.method === 'manual'">m</sup></td>
        <td class="num">{{ r.jp }}/{{ d.jp_total }}</td><td class="num"><b :style="{ color: r.pct >= 90 ? '#12683B' : '#9B2121' }">{{ r.pct }}%</b></td></tr>
      <tr v-if="!d.rows.length"><td class="muted" :colspan="d.sessions.length + 3">Belum ada peserta terkonfirmasi.</td></tr>
    </tbody></table></div>
    <Modal v-if="fix" :title="'Koreksi kehadiran · ' + fix.name" @close="fix = null">
      <p class="small muted">{{ fix.title }}</p>
      <label class="field"><span>Status</span><select v-model="fix.status"><option value="hadir">Hadir</option><option value="izin">Izin</option><option value="sakit">Sakit</option><option value="tidak_hadir">Tidak hadir</option></select></label>
      <label class="field"><span>Alasan koreksi</span><input v-model="fix.reason" placeholder="mis. ponsel mati, dicek daftar hadir kertas" /></label>
      <template #foot><button class="btn primary" :disabled="fix.reason.length < 5" @click="save">Simpan</button></template>
    </Modal>
  </div>
</template>
