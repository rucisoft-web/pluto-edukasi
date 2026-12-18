<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post, del } from '@/api';
import { session, can } from '../session';
import { tgl } from '../fmt';
import { act } from '../list';
import Modal from './Modal.vue';
const props = defineProps<{ id: number }>();
const d = ref<any>(null);
const eo = session.me!.user.kind === 'eo';
const edit = !eo && can('workshop.edit');
async function load() { d.value = await get(`workshops/${props.id}/rooming`); }
onMounted(load);
const add = ref(false);
const rm = reactive<any>({ prefix: '', start: 201, count: 25, type: 'twin', capacity: 2 });
async function addRooms() { if (await act(() => post(`workshops/${props.id}/rooms`, rm), 'Kamar ditambahkan.')) { add.value = false; load(); } }
async function auto() { const r: any = await act(() => post(`workshops/${props.id}/rooming/auto`), 'Alokasi otomatis selesai.'); if (r) load(); }
const al = ref<any>(null);
async function allocate() { if (await act(() => post(`workshops/${props.id}/rooming/allocate`, al.value), 'Peserta ditempatkan.')) { al.value = null; load(); } }
async function remove(a: any) { if (await act(() => del(`workshops/${props.id}/rooming/${a.id}`), 'Alokasi dihapus.')) load(); }
function startAlloc(p: any) {
  const w = d.value.workshop;
  const from = new Date(new Date(w.start_at).getTime() - 86400000).toISOString().slice(0, 10);
  al.value = { participant_id: p.id, name: p.name, room_id: d.value.rooms.find((r: any) => r.allocations.length < r.capacity)?.id ?? null, stay_from: from, stay_to: w.end_at.slice(0, 10), special_needs: '', diet: '' };
}
</script>
<template>
  <div v-if="d">
    <div class="stat-row">
      <div class="stat"><b>{{ d.summary.rooms }}</b><span>Kamar</span></div>
      <div class="stat"><b>{{ d.summary.allocated }}</b><span>Tamu ditempatkan</span></div>
      <div class="stat"><b>{{ d.summary.room_nights }}</b><span>Kamar-malam</span></div>
      <div class="stat"><b>{{ d.summary.person_nights }}</b><span>Orang-malam (konsumsi)</span></div>
    </div>
    <div class="toolbar">
      <a class="btn sm" :href="`/api/workshops/${id}/rooming/export`">⬇ Ekspor rooming list (XLSX)</a>
      <template v-if="edit"><button class="btn sm" @click="add = true">+ Tambah kamar</button><button class="btn sm" @click="auto">Alokasi otomatis</button></template>
      <span class="small muted">Per malam: <span v-for="(n, dte) in d.summary.per_night" :key="dte" class="pill" style="margin-right:4px">{{ tgl(String(dte)) }}: {{ n }}</span></span>
      <span v-if="Object.keys(d.summary.diet || {}).length" class="small muted">Diet: <span v-for="(n, k) in d.summary.diet" :key="k" class="pill warn" style="margin-right:4px">{{ k }} {{ n }}</span></span>
    </div>
    <div class="rooms">
      <div v-for="r in d.rooms" :key="r.id" class="room">
        <div class="row between"><b>Kamar {{ r.number }}</b><span class="small muted">{{ r.type }} · {{ r.allocations.length }}/{{ r.capacity }}</span></div>
        <div v-for="a in r.allocations" :key="a.id" class="small" style="margin-top:4px">
          {{ a.name }} <span class="muted">{{ tgl(a.stay_from) }}–{{ tgl(a.stay_to) }}</span>
          <div v-if="a.special_needs || a.diet" class="muted">{{ [a.special_needs, a.diet].filter(Boolean).join(' · ') }}</div>
          <button v-if="edit" class="link small" @click="remove(a)">lepas</button>
        </div>
      </div>
    </div>
    <template v-if="edit && d.unallocated.length">
      <h3>Belum mendapat kamar ({{ d.unallocated.length }})</h3>
      <div class="chips"><button v-for="p in d.unallocated" :key="p.id" class="btn xs" @click="startAlloc(p)">{{ p.name }}</button></div>
    </template>
    <Modal v-if="add" title="Tambah kamar" @close="add = false">
      <div class="fgrid">
        <label class="field"><span>Awalan nomor</span><input v-model="rm.prefix" placeholder="opsional" /></label>
        <label class="field"><span>Nomor awal</span><input type="number" v-model.number="rm.start" /></label>
        <label class="field"><span>Jumlah kamar</span><input type="number" v-model.number="rm.count" /></label>
        <label class="field"><span>Tipe</span><select v-model="rm.type"><option value="single">Single</option><option value="twin">Twin</option><option value="triple">Triple</option></select></label>
        <label class="field"><span>Kapasitas per kamar</span><input type="number" v-model.number="rm.capacity" /></label>
      </div>
      <template #foot><button class="btn primary" @click="addRooms">Simpan</button></template>
    </Modal>
    <Modal v-if="al" :title="'Tempatkan ' + al.name" @close="al = null">
      <div class="fgrid">
        <label class="field"><span>Kamar</span><select v-model="al.room_id"><option v-for="r in d.rooms" :key="r.id" :value="r.id" :disabled="r.allocations.length >= r.capacity">{{ r.number }} ({{ r.allocations.length }}/{{ r.capacity }})</option></select></label>
        <span />
        <label class="field"><span>Check-in</span><input type="date" v-model="al.stay_from" /></label>
        <label class="field"><span>Check-out</span><input type="date" v-model="al.stay_to" /></label>
        <label class="field"><span>Kebutuhan khusus</span><input v-model="al.special_needs" /></label>
        <label class="field"><span>Diet</span><input v-model="al.diet" /></label>
      </div>
      <template #foot><button class="btn primary" @click="allocate">Simpan</button></template>
    </Modal>
  </div>
  <div v-else class="muted">Memuat…</div>
</template>
