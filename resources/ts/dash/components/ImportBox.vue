<script setup lang="ts">
import { ref } from 'vue';
import { upload } from '@/api';
import { toast, errMsg } from '../ui';
import Modal from './Modal.vue';
const props = defineProps<{ url: string; title: string; hint: string; extra?: Record<string, any>; overwrite?: boolean }>();
const emit = defineEmits<{ (e: 'close'): void; (e: 'done'): void }>();
const file = ref<File | null>(null); const res = ref<any>(null); const ow = ref(false); const busy = ref(false);
async function send(commit: boolean) {
  if (!file.value) return;
  const fd = new FormData(); fd.append('file', file.value);
  for (const [k, v] of Object.entries(props.extra || {})) fd.append(k, String(v ?? ''));
  if (commit) fd.append('commit', '1');
  if (ow.value) fd.append('overwrite', '1');
  busy.value = true;
  try { res.value = await upload(props.url, fd); if (commit) { toast('Impor selesai.'); emit('done'); } } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
</script>
<template>
  <Modal :title="title" wide @close="emit('close')">
    <p class="hint">{{ hint }}</p>
    <div class="row wrap"><input type="file" accept=".xlsx,.csv" @change="file = ($event.target as HTMLInputElement).files?.[0] || null; res = null" style="max-width:360px" />
      <label v-if="overwrite" class="small row"><input type="checkbox" v-model="ow" /> Izinkan menimpa data terverifikasi</label>
      <button class="btn" :disabled="!file || busy" @click="send(false)">Pratinjau</button></div>
    <slot />
    <div v-if="res && res.ok === false" class="notice err">{{ res.error }}</div>
    <div v-else-if="res">
      <div class="chips gap-top"><span v-for="(n, k) in res.summary" :key="k" class="pill" :class="k === 'gagal' ? 'err' : k === 'dilewati' ? 'warn' : 'ok'">{{ k }}: {{ n }}</span></div>
      <div class="tbl-wrap" style="max-height:320px;overflow:auto"><table class="tbl"><tbody>
        <tr v-for="r in res.rows" :key="r.row"><td class="small">Baris {{ r.row }}</td><td class="small mono">{{ r.npsn || r.code }}</td><td class="small">{{ r.name }}</td><td><span class="pill" :class="r.action === 'gagal' ? 'err' : r.action === 'dilewati' ? 'warn' : 'ok'">{{ r.action }}</span></td><td class="small">{{ (r.errors || []).join('; ') }} {{ r.note || '' }}</td></tr>
      </tbody></table></div>
    </div>
    <template #foot><button class="btn primary" :disabled="!res || res.ok === false || busy" @click="send(true)">Terapkan impor</button></template>
  </Modal>
</template>
