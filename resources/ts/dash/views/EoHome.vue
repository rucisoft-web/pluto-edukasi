<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { label } from '../session';
import { tgl, tone } from '../fmt';
const d = ref<any>(null);
onMounted(async () => (d.value = await get('eo/workshops')));
</script>
<template>
  <div v-if="d">
    <div class="head"><div><h1>Workshop yang ditangani</h1><p class="muted">{{ d.organizer }} · logistik, kamar, dan konsumsi peserta</p></div></div>
    <div class="notice">Data yang ditampilkan dibatasi untuk keperluan logistik: nama tamu, kamar, tanggal menginap, kebutuhan khusus, dan diet. Data aktivitas belajar, NIP, kontak, dan tagihan tidak tersedia untuk Event Organizer.</div>
    <table class="tbl"><thead><tr><th>Kode</th><th>Workshop</th><th>Lokasi</th><th>Tanggal</th><th>Status</th><th class="num">Peserta</th><th></th></tr></thead><tbody>
      <tr v-for="w in d.data" :key="w.id"><td class="mono">{{ w.code }}</td><td>{{ w.name }}</td><td class="small">{{ w.venue_name || '-' }}</td><td class="small">{{ tgl(w.start_at) }}–{{ tgl(w.end_at) }}</td><td><span class="pill" :class="tone(w.status)">{{ label('workshop', w.status) }}</span></td><td class="num">{{ w.guests }}</td>
        <td class="right"><RouterLink class="btn sm" :to="'/rooming/' + w.id">Rooming list</RouterLink></td></tr>
      <tr v-if="!d.data.length"><td colspan="7" class="muted">Belum ada workshop.</td></tr>
    </tbody></table>
  </div>
</template>
