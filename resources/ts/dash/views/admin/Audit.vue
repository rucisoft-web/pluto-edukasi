<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { tgl } from '../../fmt';
import { useList } from '../../list';
import Pager from '../../components/Pager.vue';
const L = useList('admin/audit', { q: '', entity_type: '' });
const open = ref<number | null>(null);
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Jejak audit</h1><p class="muted">Catatan tidak dapat diubah untuk perubahan data penting, akses data pribadi, unduhan laporan, dan perubahan hak akses.</p></div></div>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari aksi, mis. unduh_laporan" @input="L.search" /><select v-model="L.f.entity_type" @change="L.load(1)"><option value="">Semua entitas</option><option v-for="e in ['User', 'GovernmentAssignment', 'Workshop', 'WorkshopParticipant', 'Certificate', 'Membership', 'Invoice', 'Payment', 'School', 'ReportSnapshot', 'Setting', 'ApiToken']" :key="e">{{ e }}</option></select></div>
  <table class="tbl"><thead><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Entitas</th><th>IP</th><th></th></tr></thead><tbody>
    <template v-for="a in L.rows.value || []" :key="a.id">
      <tr><td class="small">{{ tgl(a.occurred_at, true) }}</td><td>{{ a.actor?.name || 'sistem' }}<div class="small muted">{{ a.actor?.email }}</div></td><td class="mono small">{{ a.action }}</td><td class="small">{{ a.entity_type }} #{{ a.entity_id }}</td><td class="small mono">{{ a.ip }}</td><td><button v-if="a.before || a.after" class="btn sm ghost" @click="open = open === a.id ? null : a.id">Rincian</button></td></tr>
      <tr v-if="open === a.id"><td colspan="6"><div class="grid2 small"><pre class="pre">{{ JSON.stringify(a.before, null, 2) }}</pre><pre class="pre">{{ JSON.stringify(a.after, null, 2) }}</pre></div></td></tr>
    </template>
  </tbody></table>
  <Pager :meta="L.meta.value" @go="L.load" />
</template>
