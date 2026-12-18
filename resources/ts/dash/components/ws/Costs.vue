<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, upload } from '@/api';
import { can } from '../../session';
import { rp, tone } from '../../fmt';
import { act } from '../../list';
import { toast, errMsg } from '../../ui';
import Modal from '../Modal.vue';
const props = defineProps<{ w: any }>();
const d = ref<any>(null);
async function load() { d.value = await get(`workshops/${props.w.id}/costs`); }
onMounted(load);
const f = ref<any>(null);
async function save() {
  const fd = new FormData();
  for (const k of ['component', 'funding', 'planned_amount', 'actual_amount', 'notes']) if (f.value[k] !== null && f.value[k] !== undefined && f.value[k] !== '') fd.append(k, f.value[k]);
  if (f.value.document) fd.append('document', f.value.document);
  try { await upload(`workshops/${props.w.id}/costs` + (f.value.id ? '/' + f.value.id : ''), fd); toast('Biaya tersimpan.'); f.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function setStatus(c: any, to: string) { if (await act(() => post(`workshops/${props.w.id}/costs/${c.id}/status`, { to }), 'Status biaya diperbarui.')) load(); }
</script>
<template>
  <div v-if="d">
    <div class="stat-row">
      <div class="stat"><b>{{ rp(d.totals.program.planned) }}</b><span>Rencana biaya program</span></div>
      <div class="stat"><b>{{ rp(d.totals.program.actual) }}</b><span>Realisasi biaya program</span></div>
      <template v-if="d.internal_visible && d.totals.internal"><div class="stat"><b>{{ rp(d.totals.internal.planned) }}</b><span>Rencana biaya internal PT SEN</span></div><div class="stat"><b>{{ rp(d.totals.internal.actual) }}</b><span>Realisasi internal</span></div></template>
    </div>
    <div class="toolbar"><span class="small muted">Biaya internal PT SEN hanya terlihat oleh tim keuangan dan tidak pernah tampil di Government Portal.</span><span class="grow" /><button v-if="can('workshop.edit')" class="btn sm" @click="f = { component: '', funding: 'program', planned_amount: 0 }">+ Komponen biaya</button></div>
    <table class="tbl"><thead><tr><th>Komponen</th><th>Pendanaan</th><th class="num">Rencana</th><th class="num">Realisasi</th><th>Dokumen</th><th>Status</th><th></th></tr></thead><tbody>
      <tr v-for="c in d.data" :key="c.id"><td>{{ c.component }}</td><td>{{ c.funding }}</td><td class="num">{{ rp(c.planned_amount) }}</td><td class="num">{{ rp(c.actual_amount) }}</td>
        <td class="small"><a v-if="c.document_name" :href="`/api/workshops/${w.id}/costs/${c.id}/document`">{{ c.document_name }}</a><span v-else class="muted">-</span></td>
        <td><span class="pill" :class="tone(c.status)">{{ c.status }}</span></td>
        <td class="right nowrap"><button v-if="can('workshop.edit') && c.status === 'draft'" class="btn xs" @click="setStatus(c, 'diajukan')">Ajukan</button>
          <template v-if="can('cost.approve') && c.status === 'diajukan'"><button class="btn xs primary" @click="setStatus(c, 'disetujui')">Setujui</button> <button class="btn xs danger" @click="setStatus(c, 'ditolak')">Tolak</button></template>
          <button v-if="can('workshop.edit')" class="btn xs" @click="f = { ...c }">Ubah</button></td></tr>
      <tr v-if="!d.data.length"><td colspan="7" class="muted">Belum ada komponen biaya.</td></tr>
    </tbody></table>
    <Modal v-if="f" title="Komponen biaya" @close="f = null">
      <div class="fgrid">
        <label class="field"><span>Komponen</span><input v-model="f.component" placeholder="akomodasi, konsumsi, jasa EO…" /></label>
        <label class="field"><span>Pendanaan</span><select v-model="f.funding"><option value="program">Program (APBD/sponsor)</option><option value="internal" :disabled="!d.internal_visible">Internal PT SEN</option></select></label>
        <label class="field"><span>Rencana (Rp)</span><input type="number" v-model="f.planned_amount" /></label>
        <label class="field"><span>Realisasi (Rp)</span><input type="number" v-model="f.actual_amount" /></label>
        <label class="field full"><span>Dokumen pendukung (PDF/JPG)</span><input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="f.document = ($event.target as HTMLInputElement).files?.[0]" /></label>
        <label class="field full"><span>Catatan</span><textarea v-model="f.notes" rows="2" /></label>
      </div>
      <template #foot><button class="btn primary" @click="save">Simpan</button></template>
    </Modal>
  </div>
</template>
