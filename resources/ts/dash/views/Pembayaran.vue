<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post, upload } from '@/api';
import { can } from '../session';
import { rp, tgl, tone, localInput, fromLocal } from '../fmt';
import { act, useList } from '../list';
import { promptBox } from '../ui';
import Pager from '../components/Pager.vue';
import Modal from '../components/Modal.vue';
import Fields from '../components/Fields.vue';
const tab = ref<'pembayaran' | 'webhook'>('pembayaran');
const L = useList('payments', { status: '' });
const W = ref<any[] | null>(null);
const ed = () => can('billing.edit');
const rec = ref<any>(null);
function openRec() { rec.value = reactive({ external_ref: '', method: 'transfer', amount: '', paid_at: localInput(new Date().toISOString()), payer_name: '', proof: null }); }
async function saveRec() {
  const fd = new FormData(); const r = rec.value;
  for (const k of ['external_ref', 'method', 'amount', 'payer_name']) fd.append(k, r[k] ?? '');
  fd.append('paid_at', fromLocal(r.paid_at)); if (r.proof) fd.append('proof', r.proof);
  if (await act(() => upload('payments', fd), 'Pembayaran dicatat. Alokasikan ke invoice untuk memverifikasi.')) { rec.value = null; L.load(1); }
}
const al = ref<any>(null);
async function openAlloc(p: any) {
  const inv = (await get('invoices?status=issued,partially_paid,overdue&per_page=100')).data;
  al.value = reactive({ p, inv, alloc: {} as Record<number, any> });
}
const allocSum = () => Object.values(al.value.alloc).reduce((s: number, v: any) => s + (+v || 0), 0);
async function saveAlloc() {
  const allocations: Record<string, number> = {}; for (const [k, v] of Object.entries(al.value.alloc)) if (+(v as any) > 0) allocations[k] = +(v as any);
  if (await act(() => post(`payments/${al.value.p.id}/allocate`, { allocations }), 'Pembayaran terverifikasi dan dialokasikan.')) { al.value = null; L.load(); }
}
async function reject(p: any) { const reason = await promptBox('Tolak pembayaran', `${p.external_ref} · ${rp(p.amount)}`, 'mis. dana tidak ditemukan di rekening koran'); if (reason && (await act(() => post(`payments/${p.id}/reject`, { reason }), 'Pembayaran ditolak.'))) L.load(); }
async function go(t: any) { tab.value = t; if (t === 'webhook') W.value = (await get('webhooks')).data; else L.load(1); }
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Pembayaran</h1><p class="muted">Pembayaran transfer/manual dicatat dengan bukti, lalu diverifikasi dengan mengalokasikannya ke invoice. Webhook gateway diverifikasi tanda tangannya dan idempoten.</p></div><button v-if="ed()" class="btn primary" @click="openRec">+ Catat pembayaran</button></div>
  <div class="tabs"><button :class="{ on: tab === 'pembayaran' }" @click="go('pembayaran')">Pembayaran</button><button :class="{ on: tab === 'webhook' }" @click="go('webhook')">Webhook gateway</button></div>
  <template v-if="tab === 'pembayaran'">
    <div class="toolbar"><select v-model="L.f.status" @change="L.load(1)"><option value="">Semua</option><option value="pending">Menunggu verifikasi</option><option value="verified">Terverifikasi</option><option value="rejected">Ditolak</option></select></div>
    <table class="tbl"><thead><tr><th>Referensi</th><th>Metode</th><th>Dibayar</th><th>Pembayar</th><th class="num">Jumlah</th><th>Alokasi</th><th>Status</th><th></th></tr></thead><tbody>
      <tr v-for="p in L.rows.value || []" :key="p.id"><td class="mono small">{{ p.external_ref }}</td><td>{{ p.method }}</td><td class="small">{{ tgl(p.paid_at, true) }}</td><td>{{ p.payer_name }}</td><td class="num">{{ rp(p.amount) }}</td>
        <td class="small"><div v-for="a in p.allocations" :key="a.id"><RouterLink :to="'/tagihan/' + a.invoice_id">{{ a.invoice?.number }}</RouterLink> · {{ rp(a.amount) }}</div></td>
        <td><span class="pill" :class="tone(p.status)">{{ p.status }}</span><div v-if="p.reject_reason" class="small">{{ p.reject_reason }}</div></td>
        <td class="nowrap right"><a v-if="p.proof_path" :href="'/api/payments/' + p.id + '/proof'" target="_blank" class="btn sm ghost">Bukti</a> <template v-if="ed() && p.status === 'pending'"><button class="btn sm primary" @click="openAlloc(p)">Verifikasi & alokasi</button> <button class="btn sm ghost" @click="reject(p)">Tolak</button></template></td></tr>
    </tbody></table>
    <Pager :meta="L.meta.value" @go="L.load" />
  </template>
  <template v-else>
    <p class="small muted">Endpoint: <code>POST /api/v1/webhooks/payments/{provider}</code> dengan header <code>X-Signature</code> (HMAC-SHA256 badan permintaan memakai HUB_PAYMENT_WEBHOOK_SECRET). Event yang sama hanya diproses sekali.</p>
    <table class="tbl"><thead><tr><th>Diterima</th><th>Provider</th><th>Event</th><th>Tanda tangan</th><th>Hasil</th></tr></thead><tbody>
      <tr v-if="W && !W.length"><td colspan="5" class="muted">Belum ada webhook masuk.</td></tr>
      <tr v-for="w in W || []" :key="w.id"><td class="small">{{ tgl(w.created_at, true) }}</td><td>{{ w.provider }}</td><td class="mono small">{{ w.event_id }}</td><td><span class="pill" :class="w.signature_ok ? 'ok' : 'bad'">{{ w.signature_ok ? 'valid' : 'tidak valid' }}</span></td><td class="small">{{ w.result }}</td></tr>
    </tbody></table>
  </template>
  <Modal v-if="rec" title="Catat pembayaran" @close="rec = null">
    <Fields :model="rec" :fields="[{ k: 'external_ref', l: 'No. referensi transfer', req: true, half: true }, { k: 'method', l: 'Metode', t: 'select', o: [{ v: 'transfer', l: 'Transfer bank' }, { v: 'manual', l: 'Manual/tunai' }], half: true }, { k: 'amount', l: 'Jumlah (Rp)', t: 'number', req: true, half: true }, { k: 'paid_at', l: 'Waktu bayar (WIB)', t: 'datetime', half: true }, { k: 'payer_name', l: 'Nama pengirim' }, { k: 'proof', l: 'Bukti (PDF/JPG/PNG, maks 5 MB)', t: 'file' }]" />
    <template #foot><button class="btn" @click="rec = null">Batal</button><button class="btn primary" :disabled="!rec.external_ref || !rec.amount" @click="saveRec">Simpan</button></template>
  </Modal>
  <Modal v-if="al" :title="'Alokasikan ' + rp(al.p.amount)" wide @close="al = null">
    <table class="tbl"><thead><tr><th>Invoice</th><th>Pembayar</th><th>Jatuh tempo</th><th class="num">Sisa</th><th class="num">Alokasi</th></tr></thead><tbody>
      <tr v-for="i in al.inv" :key="i.id"><td class="mono small">{{ i.number }}</td><td class="small">{{ i.payer_name }}</td><td class="small">{{ tgl(i.due_at) }}</td><td class="num">{{ rp(i.balance) }}</td><td class="num"><input v-model="al.alloc[i.id]" type="number" style="width:140px" :placeholder="i.balance" /></td></tr>
    </tbody></table>
    <p class="small" :class="allocSum() > +al.p.amount ? 'bad-text' : 'muted'">Teralokasi {{ rp(allocSum()) }} dari {{ rp(al.p.amount) }}.</p>
    <template #foot><button class="btn" @click="al = null">Batal</button><button class="btn primary" :disabled="!allocSum() || allocSum() > +al.p.amount" @click="saveAlloc">Verifikasi</button></template>
  </Modal>
</template>
