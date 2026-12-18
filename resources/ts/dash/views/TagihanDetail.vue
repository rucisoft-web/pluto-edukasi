<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, post } from '@/api';
import { can, label } from '../session';
import { rp, tgl, tone } from '../fmt';
import { act } from '../list';
import { promptBox, confirmBox } from '../ui';
import Modal from '../components/Modal.vue';
const id = +useRoute().params.id;
const d = ref<any>(null);
const i = computed(() => d.value?.invoice);
const ed = computed(() => can('billing.edit'));
async function load() { d.value = await get('invoices/' + id); }
async function issue() { if (await confirmBox('Terbitkan invoice', 'Setelah terbit, nomor dan isi invoice tidak dapat diubah. Koreksi hanya melalui credit note atau void.', 'Terbitkan')) { if (await act(() => post(`invoices/${id}/issue`, {}), 'Invoice terbit.')) load(); } }
async function voidIt() { const reason = await promptBox('Void invoice', 'Invoice dibatalkan dan tetap tersimpan untuk audit.', 'Alasan pembatalan', 'Void'); if (reason && (await act(() => post(`invoices/${id}/void`, { reason }), 'Invoice di-void.'))) load(); }
const cr = ref<any>(null);
async function credit() { if (await act(() => post(`invoices/${id}/credit`, cr.value), 'Credit note diterbitkan.')) { cr.value = null; load(); } }
onMounted(load);
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <template v-else>
    <div class="head"><div><RouterLink to="/tagihan" class="small">‹ Invoice</RouterLink><h1 class="mono">{{ i.number }}</h1><p class="muted">{{ i.payer_name }}</p></div>
      <div class="row"><span class="pill" :class="tone(i.status)">{{ label('invoice', i.status) }}</span><a :href="'/cetak/invoice/' + i.id" target="_blank" class="btn sm">🖨 Cetak / PDF</a>
        <template v-if="ed"><button v-if="i.status === 'draft'" class="btn sm primary" @click="issue">Terbitkan</button><button v-if="['issued', 'partially_paid', 'overdue', 'paid'].includes(i.status) && +d.balance > 0" class="btn sm" @click="cr = reactive({ amount: d.balance, reason: '' })">Credit note</button><button v-if="['draft', 'issued', 'overdue'].includes(i.status) && +i.paid_amount === 0" class="btn sm ghost" @click="voidIt">Void</button></template></div></div>
    <div class="grid2">
      <div class="card"><dl class="dl"><dt>Kontrak</dt><dd><RouterLink v-if="i.membership" :to="'/kontrak/' + i.membership_id">{{ i.membership.number }}</RouterLink><span v-else>-</span></dd><dt>Alamat</dt><dd>{{ i.billing_address || '-' }}</dd><dt>Periode</dt><dd>{{ i.period_start ? tgl(i.period_start) + ' – ' + tgl(i.period_end) : '-' }}</dd><dt>Terbit</dt><dd>{{ tgl(i.issued_at) }}</dd><dt>Jatuh tempo</dt><dd>{{ tgl(i.due_at) }}</dd><dt>Sumber dana</dt><dd>{{ label('funding', i.funding_source) }}</dd><dt>Catatan</dt><dd>{{ i.notes || '-' }}</dd><dt v-if="i.void_reason">Alasan void</dt><dd v-if="i.void_reason">{{ i.void_reason }}</dd></dl></div>
      <div class="card"><dl class="dl"><dt>Subtotal</dt><dd class="num">{{ rp(i.subtotal) }}</dd><dt>Diskon</dt><dd class="num">{{ rp(i.discount) }}</dd><dt>Pajak</dt><dd class="num">{{ rp(i.tax) }}</dd><dt><b>Total</b></dt><dd class="num"><b>{{ rp(i.total) }}</b></dd><dt>Dibayar</dt><dd class="num">{{ rp(i.paid_amount) }}</dd><dt>Kredit</dt><dd class="num">{{ rp(i.credit_amount) }}</dd><dt><b>Sisa</b></dt><dd class="num"><b>{{ rp(d.balance) }}</b></dd></dl></div>
    </div>
    <div class="card gap-top"><h3>Rincian</h3><table class="tbl"><thead><tr><th>Uraian</th><th class="num">Qty</th><th class="num">Harga</th><th class="num">Pajak</th><th class="num">Jumlah</th></tr></thead><tbody><tr v-for="it in i.items" :key="it.id"><td>{{ it.description }}</td><td class="num">{{ +it.quantity }}</td><td class="num">{{ rp(it.unit_price) }}</td><td class="num">{{ rp(it.tax) }}</td><td class="num">{{ rp(it.line_total) }}</td></tr></tbody></table></div>
    <div class="grid2 gap-top">
      <div class="card"><h3>Pembayaran teralokasi</h3><table class="tbl"><tr v-for="a in i.allocations" :key="a.id"><td class="mono small">{{ a.payment?.external_ref }}</td><td class="small">{{ tgl(a.payment?.paid_at) }}</td><td class="num">{{ rp(a.amount) }}</td></tr><tr v-if="!i.allocations.length"><td class="muted">Belum ada.</td></tr></table></div>
      <div class="card"><h3>Credit note</h3><table class="tbl"><tr v-for="c in i.credits" :key="c.id"><td class="mono small">{{ c.number }}</td><td class="small">{{ c.reason }}</td><td class="num">{{ rp(c.amount) }}</td></tr><tr v-if="!i.credits.length"><td class="muted">Belum ada.</td></tr></table></div>
    </div>
    <div class="card gap-top"><h3>Riwayat</h3><table class="tbl"><tr v-for="a in d.audit" :key="a.id"><td class="small">{{ tgl(a.occurred_at, true) }}</td><td>{{ a.action }}</td><td class="small">{{ a.actor?.name }}</td></tr></table></div>
  </template>
  <Modal v-if="cr" title="Terbitkan credit note" @close="cr = null">
    <label class="field"><span>Nilai (maks. {{ rp(d.balance) }})</span><input v-model="cr.amount" type="number" /></label>
    <label class="field"><span>Alasan</span><textarea v-model="cr.reason" rows="3" /></label>
    <template #foot><button class="btn" @click="cr = null">Batal</button><button class="btn primary" :disabled="cr.reason.length < 5" @click="credit">Terbitkan</button></template>
  </Modal>
</template>
