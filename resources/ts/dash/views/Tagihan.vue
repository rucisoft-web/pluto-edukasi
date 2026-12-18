<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post } from '@/api';
import { can, label, session } from '../session';
import { rp, tgl, tone } from '../fmt';
import { act, useList } from '../list';
import Tbl from '../components/Tbl.vue';
import Pager from '../components/Pager.vue';
import Modal from '../components/Modal.vue';
import Fields from '../components/Fields.vue';
const router = useRouter();
const L = useList('invoices', { status: '', q: '' });
const sum = ref<any>(null);
const nw = ref<any>(null); const orgs = ref<any[]>([]);
const AG: Record<string, string> = { belum_jatuh_tempo: 'Belum jatuh tempo', '1_30': '1–30 hari', '31_60': '31–60 hari', '61_90': '61–90 hari', lebih_90: '> 90 hari' };
async function open() { if (!orgs.value.length) orgs.value = (await get('organizations')).data; nw.value = reactive({ payer_name: '', payer_org_id: null, billing_address: '', funding_source: '', notes: '', items: [{ description: '', quantity: 1, unit_price: 0, tax_rate: 0 }] }); }
function onOrg() { const o = orgs.value.find((x) => x.id === nw.value.payer_org_id); if (o) { nw.value.payer_name = o.name; nw.value.billing_address = o.address || ''; } }
const total = () => nw.value.items.reduce((s: number, i: any) => s + (+i.quantity || 0) * (+i.unit_price || 0) * (1 + (+i.tax_rate || 0) / 100), 0);
async function save() { const r: any = await act(() => post('invoices', nw.value), 'Invoice draft dibuat.'); if (r) router.push('/tagihan/' + r.id); }
onMounted(async () => { L.load(1); if (can('finance.internal')) sum.value = await get('billing/summary'); });
</script>
<template>
  <div class="head"><div><h1>Invoice</h1><p class="muted">Nomor invoice berurutan dan tidak dapat diubah setelah terbit. Koreksi memakai credit note atau void dengan alasan.</p></div><button v-if="can('billing.edit')" class="btn primary" @click="open">+ Invoice manual</button></div>
  <template v-if="sum">
    <div class="kpis"><div class="kpi"><small>Piutang</small><b>{{ rp(sum.receivable) }}</b></div><div class="kpi"><small>Kas diterima</small><b>{{ rp(sum.cash_received) }}</b></div><div class="kpi"><small>Pendapatan kontraktual</small><b>{{ rp(sum.contract_revenue) }}</b></div><div class="kpi"><small>MRR / ARR</small><b class="sm">{{ rp(sum.mrr) }} / {{ rp(sum.arr) }}</b></div><div class="kpi"><small>Jatuh tempo · pembayaran menunggu</small><b>{{ sum.overdue_count }} · {{ sum.pending_payments }}</b></div></div>
    <div class="card gap-top"><h3>Umur piutang</h3><div class="aging"><div v-for="(v, k) in sum.aging" :key="k"><small>{{ AG[k] || k }}</small><b>{{ rp(v) }}</b></div></div></div>
  </template>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari nomor / pembayar" @input="L.search" /><select v-model="L.f.status" @change="L.load(1)"><option value="">Semua status</option><option v-for="(t, k) in session.me!.labels.invoice" :key="k" :value="k">{{ t }}</option></select></div>
  <Tbl :rows="L.rows.value" :cols="[{ k: 'number', l: 'Nomor' }, { k: 'payer_name', l: 'Pembayar' }, { k: 'issued_at', l: 'Terbit', f: (r) => tgl(r.issued_at) }, { k: 'due_at', l: 'Jatuh tempo', f: (r) => tgl(r.due_at) }, { k: 'total', l: 'Total', cls: 'num', f: (r) => rp(r.total) }, { k: 'balance', l: 'Sisa', cls: 'num', f: (r) => rp(r.balance) }, { k: 'status', l: 'Status' }]">
    <template #c-number="{ r }"><RouterLink :to="'/tagihan/' + r.id" class="mono">{{ r.number }}</RouterLink></template>
    <template #c-status="{ r }"><span class="pill" :class="tone(r.status)">{{ label('invoice', r.status) }}</span></template>
  </Tbl>
  <Pager :meta="L.meta.value" @go="L.load" />
  <Modal v-if="nw" title="Invoice manual" wide @close="nw = null">
    <label class="field"><span>Organisasi (opsional)</span><select v-model="nw.payer_org_id" @change="onOrg"><option :value="null">—</option><option v-for="o in orgs" :key="o.id" :value="o.id">{{ o.name }}</option></select></label>
    <Fields :model="nw" :fields="[{ k: 'payer_name', l: 'Nama pembayar', req: true, half: true }, { k: 'funding_source', l: 'Sumber dana', t: 'select', o: Object.entries(session.me!.labels.funding).map(([v, l]) => ({ v, l: String(l) })), half: true }, { k: 'billing_address', l: 'Alamat penagihan' }, { k: 'notes', l: 'Catatan', t: 'textarea' }]" />
    <table class="tbl gap-top"><thead><tr><th>Uraian</th><th class="num">Qty</th><th class="num">Harga satuan</th><th class="num">PPN %</th><th></th></tr></thead><tbody>
      <tr v-for="(it, i) in nw.items" :key="i"><td><input v-model="it.description" style="width:100%" /></td><td><input v-model="it.quantity" type="number" step="0.01" style="width:80px" /></td><td><input v-model="it.unit_price" type="number" style="width:140px" /></td><td><input v-model="it.tax_rate" type="number" style="width:60px" /></td><td><button class="btn sm ghost" @click="nw.items.splice(i, 1)">✕</button></td></tr>
    </tbody></table>
    <div class="row between gap-top"><button class="btn sm" @click="nw.items.push({ description: '', quantity: 1, unit_price: 0, tax_rate: 0 })">+ Baris</button><b>Total ± {{ rp(total()) }}</b></div>
    <template #foot><button class="btn" @click="nw = null">Batal</button><button class="btn primary" :disabled="!nw.payer_name || !nw.items.length" @click="save">Simpan draft</button></template>
  </Modal>
</template>
