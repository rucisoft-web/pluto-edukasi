<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post } from '@/api';
import { can, label, session } from '../session';
import { rp, tgl, tone, isoDate } from '../fmt';
import { act, useList } from '../list';
import Tbl from '../components/Tbl.vue';
import Pager from '../components/Pager.vue';
import Modal from '../components/Modal.vue';
import Fields from '../components/Fields.vue';
const router = useRouter();
const L = useList('contracts', { status: '', q: '', expiring: '' });
const nw = ref<any>(null); const plans = ref<any[]>([]); const orgs = ref<any[]>([]); const gurus = ref<any[]>([]);
async function open() {
  if (!plans.value.length) { plans.value = (await get('plans')).data.filter((p: any) => p.active); orgs.value = (await get('organizations')).data; }
  nw.value = reactive({ payer: 'org', plan_id: null, payer_org_id: null, payer_user_id: null, funding_source: 'apbd', period_start: isoDate(new Date()), months: 12, seat_limit: 1, price: null, notes: '', q: '' });
}
async function findGuru() { gurus.value = (await get('teachers?q=' + encodeURIComponent(nw.value.q))).data; }
function onPlan() { const p = plans.value.find((x) => x.id === nw.value.plan_id); if (p) { nw.value.months = p.duration_months; nw.value.seat_limit = p.default_seats; } }
async function save() {
  const d = { ...nw.value }; if (d.payer === 'org') d.payer_user_id = null; else d.payer_org_id = null;
  const r: any = await act(() => post('contracts', d), 'Kontrak dibuat dengan status menunggu aktivasi.');
  if (r) router.push('/kontrak/' + (r.id ?? r.contract?.id));
}
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Kontrak & seat</h1><p class="muted">Kontrak keanggotaan individu, sekolah, dan program pemerintah. Seat guru diberikan per kontrak dengan masa berlaku.</p></div><button v-if="can('membership.edit')" class="btn primary" @click="open">+ Kontrak baru</button></div>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari nomor / pembayar" @input="L.search" /><select v-model="L.f.status" @change="L.load(1)"><option value="">Semua status</option><option v-for="(t, k) in session.me!.labels.membership" :key="k" :value="k">{{ t }}</option></select><label class="row small"><input type="checkbox" :checked="!!L.f.expiring" @change="L.f.expiring = ($event.target as HTMLInputElement).checked ? 1 : ''; L.load(1)" /> Berakhir ≤ 30 hari</label></div>
  <Tbl :rows="L.rows.value" :cols="[{ k: 'number', l: 'Nomor' }, { k: 'payer', l: 'Pembayar' }, { k: 'plan.name', l: 'Paket' }, { k: 'funding', l: 'Sumber dana' }, { k: 'period', l: 'Periode' }, { k: 'seats', l: 'Seat', cls: 'num' }, { k: 'price', l: 'Harga/seat/bln', cls: 'num' }, { k: 'status', l: 'Status' }]">
    <template #c-number="{ r }"><RouterLink :to="'/kontrak/' + r.id" class="mono">{{ r.number }}</RouterLink></template>
    <template #c-payer="{ r }">{{ r.payer_org?.name || r.payer_user?.name }}<div v-if="r.school" class="small muted">{{ r.school.name }}</div></template>
    <template #c-funding="{ r }">{{ label('funding', r.funding_source) }}</template>
    <template #c-period="{ r }"><span class="small">{{ tgl(r.period_start) }} – {{ tgl(r.period_end) }}</span><span v-if="r.expiring_soon" class="pill warn">segera berakhir</span></template>
    <template #c-seats="{ r }">{{ r.seats_active }} / {{ r.seat_limit }}</template>
    <template #c-price="{ r }">{{ rp(r.price) }}</template>
    <template #c-status="{ r }"><span class="pill" :class="tone(r.status)">{{ label('membership', r.status) }}</span></template>
  </Tbl>
  <Pager :meta="L.meta.value" @go="L.load" />
  <Modal v-if="nw" title="Kontrak baru" @close="nw = null">
    <div class="row gap-bottom"><label class="row"><input type="radio" v-model="nw.payer" value="org" /> Organisasi / pemda / sekolah</label><label class="row"><input type="radio" v-model="nw.payer" value="guru" /> Guru individu</label></div>
    <label v-if="nw.payer === 'org'" class="field"><span>Organisasi pembayar *</span><select v-model="nw.payer_org_id"><option v-for="o in orgs" :key="o.id" :value="o.id">{{ o.name }}</option></select></label>
    <div v-else><div class="row"><input v-model="nw.q" placeholder="Cari guru (nama/email)" @keyup.enter="findGuru" /><button class="btn sm" @click="findGuru">Cari</button></div>
      <select v-model="nw.payer_user_id" class="gap-top" style="width:100%"><option :value="null">— pilih guru —</option><option v-for="g in gurus" :key="g.id" :value="g.id">{{ g.name }} · {{ g.email }}</option></select></div>
    <div class="gap-top"><label class="field"><span>Paket *</span><select v-model="nw.plan_id" @change="onPlan"><option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }} (v{{ p.version }}) · {{ rp(p.price) }}/seat/bulan</option></select></label></div>
    <Fields :model="nw" :fields="[{ k: 'funding_source', l: 'Sumber dana', t: 'select', o: Object.entries(session.me!.labels.funding).map(([v, l]) => ({ v, l: String(l) })), half: true }, { k: 'period_start', l: 'Mulai', t: 'date', half: true }, { k: 'months', l: 'Durasi (bulan)', t: 'number', half: true }, { k: 'seat_limit', l: 'Jumlah seat', t: 'number', half: true }, { k: 'price', l: 'Harga/seat/bulan khusus (opsional)', t: 'number', hint: 'Kosongkan untuk memakai harga paket', half: true }, { k: 'notes', l: 'Catatan', t: 'textarea' }]" />
    <p v-if="nw.funding_source === 'bos'" class="small warn-text">Dana BOS memerlukan validasi bendahara sekolah sebelum aktivasi.</p>
    <template #foot><button class="btn" @click="nw = null">Batal</button><button class="btn primary" :disabled="!nw.plan_id || !(nw.payer_org_id || nw.payer_user_id)" @click="save">Buat kontrak</button></template>
  </Modal>
</template>
