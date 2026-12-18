<script setup lang="ts">
import { onMounted } from 'vue';
import { label } from '../session';
import { tone } from '../fmt';
import { useList } from '../list';
import Tbl from '../components/Tbl.vue';
import Pager from '../components/Pager.vue';
const L = useList('teachers', { q: '' });
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Guru</h1><p class="muted">Satu akun guru (UUID) dipakai lintas Pluto Studio, Kelas, Marketplace, dan Player.</p></div></div>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari nama / email" @input="L.search" /></div>
  <Tbl :rows="L.rows.value" :cols="[{ k: 'name', l: 'Nama' }, { k: 'school.name', l: 'Sekolah' }, { k: 'subject', l: 'Mapel' }, { k: 'workshops', l: 'Workshop', cls: 'num' }, { k: 'activity', l: 'Aktivitas 30 hari' }, { k: 'status', l: 'Akun' }]">
    <template #c-name="{ r }"><RouterLink :to="'/guru/' + r.id">{{ r.name }}</RouterLink><div class="small muted">{{ r.email }}</div></template>
    <template #c-activity="{ r }"><span v-if="r.activity" class="pill" :class="tone(r.activity.class)">{{ label('activity', r.activity.class) }}</span></template>
    <template #c-status="{ r }"><span class="pill" :class="tone(r.status)">{{ r.status }}</span></template>
  </Tbl>
  <Pager :meta="L.meta.value" @go="L.load" />
</template>
