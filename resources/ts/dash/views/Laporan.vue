<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { session } from '../session';
import { tgl, since } from '../fmt';
import { act } from '../list';
const rows = ref<any[] | null>(null);
const programs = ref<any[]>([]);
const f = reactive<any>({ type: 'ringkasan', format: 'xlsx', program_id: null, from: '', to: '' });
const types = computed(() => Object.entries(session.me!.labels.reports || {}).map(([v, l]) => ({ v, l: String(l) })));
let timer: any;
async function load() { rows.value = (await get('reports')).data; if ((rows.value || []).some((r) => ['antre', 'proses'].includes(r.status))) { clearTimeout(timer); timer = setTimeout(load, 2500); } }
async function req() { if (await act(() => post('reports', f), 'Permintaan laporan diterima dan sedang disiapkan.')) load(); }
onMounted(async () => { load(); try { programs.value = session.me!.user.kind === 'pemerintah' ? (await get('gov/dashboard')).programs : (await get('programs')).data; } catch { programs.value = []; } });
onBeforeUnmount(() => clearTimeout(timer));
</script>
<template>
  <div class="head"><div><h1>Laporan</h1><p class="muted">Laporan dibuat di latar belakang sesuai scope akses Anda, diberi versi data, dan diunduh lewat tautan bertanda tangan yang kedaluwarsa. Setiap unduhan tercatat di jejak audit.</p></div></div>
  <div class="card"><div class="fgrid">
    <label class="field"><span>Jenis laporan</span><select v-model="f.type"><option v-for="t in types" :key="t.v" :value="t.v">{{ t.l }}</option></select></label>
    <label class="field half"><span>Format</span><select v-model="f.format"><option value="xlsx">Excel (XLSX)</option><option value="pdf">PDF</option></select></label>
    <label class="field half"><span>Program</span><select v-model="f.program_id"><option :value="null">Program aktif</option><option v-for="p in programs" :key="p.id" :value="p.id">{{ p.code }} · {{ p.name }}</option></select></label>
    <label class="field half"><span>Dari</span><input v-model="f.from" type="date" /></label><label class="field half"><span>Sampai</span><input v-model="f.to" type="date" /></label>
  </div><div class="row end gap-top"><button class="btn primary" @click="req">Buat laporan</button></div></div>
  <table class="tbl gap-top"><thead><tr><th>Diminta</th><th>Laporan</th><th>Format</th><th>Scope</th><th>Versi data</th><th>Status</th><th></th></tr></thead><tbody>
    <tr v-if="rows && !rows.length"><td colspan="7" class="muted">Belum ada laporan.</td></tr>
    <tr v-for="r in rows || []" :key="r.id"><td class="small">{{ tgl(r.created_at, true) }}</td><td>{{ r.title }}</td><td>{{ r.format.toUpperCase() }}</td><td class="small">{{ (r.scope || []).map((x: any) => x.text + ' (' + x.perm + ')').join('; ') }}</td><td class="small mono">{{ r.data_version }}</td><td><span class="pill" :class="r.status === 'selesai' ? 'ok' : r.status === 'gagal' ? 'bad' : 'warn'">{{ r.status }}</span><div v-if="r.error" class="small bad-text">{{ r.error }}</div></td>
      <td class="right"><a v-if="r.download_url" :href="r.download_url" class="btn sm primary">⬇ Unduh</a><span v-else-if="r.completed_at" class="small muted">{{ since(r.completed_at) }}</span></td></tr>
  </tbody></table>
</template>
