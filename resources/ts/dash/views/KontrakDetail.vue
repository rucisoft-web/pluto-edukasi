<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post } from '@/api';
import { can, label } from '../session';
import { rp, tgl, tone, isoDate } from '../fmt';
import { act } from '../list';
import { promptBox, confirmBox } from '../ui';
import Modal from '../components/Modal.vue';
import Fields from '../components/Fields.vue';
const route = useRoute(); const router = useRouter();
const id = +route.params.id;
const d = ref<any>(null);
const c = computed(() => d.value?.contract);
const ed = computed(() => can('membership.edit'));
async function load() { d.value = await get('contracts/' + id); }
async function activate() {
  const ref_ = c.value.funding_source === 'mandiri' ? '' : await promptBox('Aktifkan kontrak', 'Masukkan nomor dokumen persetujuan (SPK/PKS/validasi bendahara BOS).', 'mis. SPK 027/Disdik/VII/2026', 'Aktifkan', 3);
  if (ref_ === null) return;
  if (await act(() => post(`contracts/${id}/activate`, { approval_ref: ref_ }), 'Kontrak aktif. Hak akses seat dikirim ke ekosistem.')) load();
}
async function status(to: string) { const reason = await promptBox(to === 'suspended' ? 'Tangguhkan kontrak' : 'Batalkan kontrak', 'Akses seat akan dihentikan sesuai status.'); if (reason && (await act(() => post(`contracts/${id}/status`, { to, reason }), 'Status kontrak diperbarui.'))) load(); }
const rn = ref<any>(null);
function openRenew() { rn.value = reactive({ months: 12, price: null, seat_limit: c.value.seat_limit, approval_ref: '' }); }
async function renew() { const r: any = await act(() => post(`contracts/${id}/renew`, rn.value), 'Kontrak perpanjangan dibuat.'); if (r) { rn.value = null; router.push('/kontrak/' + r.id); } }
const seat = ref<any>(null);
function openSeat() { seat.value = reactive({ mode: 'add', email: '', valid_from: isoDate(new Date()) }); }
async function saveSeat() {
  const s = seat.value;
  const ok = s.mode === 'add' ? await act(() => post(`contracts/${id}/seats`, { email: s.email, valid_from: s.valid_from }), 'Seat diberikan.')
    : s.mode === 'transfer' ? await act(() => post(`contracts/${id}/seats/${s.sid}/transfer`, { email: s.email, effective: s.valid_from, reason: s.reason }), 'Seat dipindahkan.')
    : await act(() => post(`contracts/${id}/seats/${s.sid}/end`, { date: s.valid_from, reason: s.reason }), 'Seat diakhiri.');
  if (ok) { seat.value = null; load(); }
}
async function invoice() { if (await confirmBox('Buat invoice', `Invoice draft dibuat dari kontrak ${c.value.number} (${c.value.seat_limit} seat × ${months.value} bulan × ${rp(c.value.price)}).`)) { const r: any = await act(() => post('invoices', { membership_id: id }), 'Invoice draft dibuat.'); if (r) router.push('/tagihan/' + r.id); } }
const today = isoDate(new Date());
const months = computed(() => c.value ? Math.max(1, Math.round((new Date(c.value.period_end).getTime() - new Date(c.value.period_start).getTime()) / 86400000 / 30.44)) : 0);
onMounted(load);
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <template v-else>
    <div class="head"><div><RouterLink to="/kontrak" class="small">‹ Kontrak</RouterLink><h1 class="mono">{{ c.number }}</h1><p class="muted">{{ c.payer_org?.name || c.payer_user?.name }} · {{ c.plan.name }} v{{ c.plan.version }}</p></div>
      <div class="row"><span class="pill" :class="tone(c.status)">{{ label('membership', c.status) }}</span>
        <template v-if="ed"><button v-if="c.status === 'pending' || c.status === 'suspended'" class="btn primary sm" @click="activate">Aktifkan</button><button v-if="c.status === 'active'" class="btn sm" @click="status('suspended')">Tangguhkan</button><button v-if="['pending', 'active', 'suspended'].includes(c.status)" class="btn sm ghost" @click="status('cancelled')">Batalkan</button><button v-if="['active', 'expired'].includes(c.status)" class="btn sm" @click="openRenew">Perpanjang</button></template>
        <button v-if="can('billing.edit')" class="btn sm" @click="invoice">Buat invoice</button></div></div>
    <div class="grid2">
      <div class="card"><h3>Ketentuan</h3><dl class="dl"><dt>Periode</dt><dd>{{ tgl(c.period_start) }} – {{ tgl(c.period_end) }} <span v-if="c.expiring_soon" class="pill warn">segera berakhir</span></dd><dt>Sumber dana</dt><dd>{{ label('funding', c.funding_source) }}</dd><dt>Harga / seat / bulan</dt><dd>{{ rp(c.price) }}</dd><dt>Seat</dt><dd>{{ d.seats_active }} aktif dari {{ c.seat_limit }}</dd><dt>Nilai kontrak</dt><dd>{{ rp(+c.price * c.seat_limit * months) }} <span class="small muted">({{ c.seat_limit }} seat × {{ months }} bulan)</span></dd><dt>Persetujuan</dt><dd>{{ c.approval_ref || '-' }} <span v-if="c.approved_at" class="small muted">({{ tgl(c.approved_at) }})</span></dd><dt>Workshop</dt><dd>{{ c.workshop ? c.workshop.code + ' · ' + c.workshop.name : '-' }}</dd><dt>Catatan</dt><dd>{{ c.notes || '-' }}</dd></dl>
        <p v-if="d.previous" class="small">Perpanjangan dari <RouterLink :to="'/kontrak/' + d.previous.id">{{ d.previous.number }}</RouterLink></p>
        <p v-for="x in d.renewals" :key="x.id" class="small">Diperpanjang menjadi <RouterLink :to="'/kontrak/' + x.id">{{ x.number }}</RouterLink> ({{ label('membership', x.status) }})</p></div>
      <div class="card"><h3>Invoice</h3><table class="tbl"><tr v-for="i in d.invoices" :key="i.id"><td><RouterLink :to="'/tagihan/' + i.id" class="mono">{{ i.number }}</RouterLink><div class="small muted">{{ i.notes }}</div></td><td class="num">{{ rp(i.total) }}</td><td><span class="pill" :class="tone(i.status)">{{ label('invoice', i.status) }}</span></td></tr><tr v-if="!d.invoices.length"><td class="muted">Belum ada invoice.</td></tr></table></div>
    </div>
    <div class="card gap-top"><div class="row between"><h3>Seat guru ({{ d.seats.length }})</h3><button v-if="ed && c.status === 'active' && d.seats_active < c.seat_limit" class="btn sm primary" @click="openSeat">+ Beri seat</button></div>
      <table class="tbl"><thead><tr><th>Guru</th><th>Berlaku</th><th>Status</th><th></th></tr></thead><tbody>
        <tr v-for="s in d.seats.slice(0, 200)" :key="s.id" :class="{ dim: isoDate(new Date(s.valid_to)) < today }"><td>{{ s.user?.name }}<div class="small muted">{{ s.user?.email }}</div></td><td class="small">{{ tgl(s.valid_from) }} – {{ tgl(s.valid_to) }}</td><td class="small">{{ isoDate(new Date(s.valid_to)) < today ? 'berakhir' : 'aktif' }}{{ s.end_reason ? ' · ' + s.end_reason : '' }}</td>
          <td class="nowrap right"><template v-if="ed && isoDate(new Date(s.valid_to)) >= today"><button class="btn sm ghost" @click="seat = reactive({ mode: 'transfer', sid: s.id, email: '', valid_from: today, reason: '' })">Pindahkan</button> <button class="btn sm ghost" @click="seat = reactive({ mode: 'end', sid: s.id, valid_from: today, reason: '' })">Akhiri</button></template></td></tr>
      </tbody></table><p v-if="d.seats.length > 200" class="small muted">Menampilkan 200 dari {{ d.seats.length }} seat.</p></div>
    <div class="card gap-top"><h3>Riwayat</h3><table class="tbl"><tr v-for="a in d.audit" :key="a.id"><td class="small">{{ tgl(a.occurred_at, true) }}</td><td>{{ a.action }}</td><td class="small">{{ a.actor?.name }}</td></tr></table></div>
  </template>
  <Modal v-if="rn" title="Perpanjang kontrak" @close="rn = null">
    <Fields :model="rn" :fields="[{ k: 'months', l: 'Durasi (bulan)', t: 'number', half: true }, { k: 'seat_limit', l: 'Jumlah seat', t: 'number', half: true }, { k: 'price', l: 'Harga/seat/bulan baru (opsional)', t: 'number', half: true }, { k: 'approval_ref', l: 'Dokumen persetujuan', half: true }]" />
    <p class="small muted">Periode baru dimulai sehari setelah kontrak ini berakhir. Kontrak lama tetap tersimpan.</p>
    <template #foot><button class="btn" @click="rn = null">Batal</button><button class="btn primary" @click="renew">Buat perpanjangan</button></template>
  </Modal>
  <Modal v-if="seat" :title="seat.mode === 'add' ? 'Beri seat' : seat.mode === 'transfer' ? 'Pindahkan seat' : 'Akhiri seat'" @close="seat = null">
    <Fields :model="seat" :fields="[...(seat.mode !== 'end' ? [{ k: 'email', l: 'Email guru penerima', t: 'email' as const, req: true }] : []), { k: 'valid_from', l: seat.mode === 'add' ? 'Berlaku mulai' : 'Tanggal efektif', t: 'date' }, ...(seat.mode !== 'add' ? [{ k: 'reason', l: 'Alasan', t: 'textarea' as const, req: true }] : [])]" />
    <template #foot><button class="btn" @click="seat = null">Batal</button><button class="btn primary" @click="saveSeat">Simpan</button></template>
  </Modal>
</template>
