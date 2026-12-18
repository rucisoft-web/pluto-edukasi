<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, del } from '@/api';
import { tgl, since } from '../../fmt';
import { act } from '../../list';
import { confirmBox } from '../../ui';
const rows = ref<any[] | null>(null); const nw = ref({ name: '', source: 'STUDIO' }); const shown = ref<string | null>(null);
async function load() { rows.value = (await get('admin/service-tokens')).data; }
async function create() { const r: any = await act(() => post('admin/service-tokens', nw.value), 'Token dibuat.'); if (r) { shown.value = r.token; nw.value.name = ''; load(); } }
async function revoke(t: any) { if (await confirmBox('Cabut token', `${t.name} tidak dapat lagi mengirim data.`, 'Cabut', true)) { if (await act(() => del('admin/service-tokens/' + t.id), 'Token dicabut.')) load(); } }
const origin = location.origin;
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Integrasi ekosistem</h1><p class="muted">Token layanan untuk Pluto Studio, Kelas, Marketplace, dan Player. Token hanya ditampilkan sekali; yang tersimpan hanyalah hash-nya.</p></div></div>
  <div class="card"><h3>Endpoint API v1</h3><table class="tbl small">
    <tr><td class="mono">POST {{ origin }}/api/v1/auth/token</td><td>Tukar kredensial guru/perangkat menjadi token (Studio, Kelas, Player)</td></tr>
    <tr><td class="mono">POST {{ origin }}/api/v1/events/batch</td><td>Kirim batch event aktivitas (token layanan; idempoten per event_id)</td></tr>
    <tr><td class="mono">POST {{ origin }}/api/v1/player/sync</td><td>Sinkron offline Player/IFP (token perangkat)</td></tr>
    <tr><td class="mono">GET {{ origin }}/api/v1/memberships/me</td><td>Hak akses guru + token entitlement bertanda tangan untuk mode offline</td></tr>
    <tr><td class="mono">GET {{ origin }}/api/v1/schools</td><td>Data induk sekolah (NPSN)</td></tr>
    <tr><td class="mono">POST {{ origin }}/api/v1/workshops/{id}/register · /attendance/check-in</td><td>Registrasi workshop dan presensi QR dari aplikasi guru</td></tr>
    <tr><td class="mono">GET {{ origin }}/api/v1/government/*</td><td>Dashboard, peta, sekolah, guru, tindak lanjut untuk aplikasi pejabat</td></tr>
    <tr><td class="mono">POST {{ origin }}/api/v1/webhooks/payments/{provider}</td><td>Webhook payment gateway (X-Signature HMAC)</td></tr>
  </table><p class="small muted">Spesifikasi lengkap: <a href="/openapi.yaml" target="_blank">openapi.yaml</a>. Header: <code>Authorization: Bearer &lt;token&gt;</code>.</p></div>
  <div class="card gap-top"><h3>Token layanan</h3>
    <div class="row"><input v-model="nw.name" placeholder="Nama token, mis. Pluto Studio produksi" style="flex:1" /><select v-model="nw.source"><option>STUDIO</option><option>KELAS</option><option>MARKETPLACE</option><option>PLAYER</option></select><button class="btn primary" :disabled="!nw.name" @click="create">Buat token</button></div>
    <div v-if="shown" class="notice gap-top"><b>Salin token sekarang — tidak akan ditampilkan lagi:</b><div class="mono" style="word-break:break-all">{{ shown }}</div></div>
    <table class="tbl gap-top"><thead><tr><th>Nama</th><th>Sumber</th><th>Kemampuan</th><th>Terakhir dipakai</th><th>Dibuat</th><th></th></tr></thead><tbody>
      <tr v-for="t in rows || []" :key="t.id" :class="{ dim: t.revoked_at }"><td>{{ t.name }}</td><td>{{ t.source }}</td><td class="small">{{ (t.abilities || []).join(', ') }}</td><td class="small">{{ t.last_used_at ? since(t.last_used_at) : 'belum' }}</td><td class="small">{{ tgl(t.created_at) }}</td><td class="right"><span v-if="t.revoked_at" class="small">dicabut {{ tgl(t.revoked_at) }}</span><button v-else class="btn sm ghost" @click="revoke(t)">Cabut</button></td></tr>
    </tbody></table></div>
</template>
