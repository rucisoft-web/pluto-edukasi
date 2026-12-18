<script setup lang="ts">
import { computed } from 'vue';
import { label } from '../session';
const props = defineProps<{ classes: Record<string, number> }>();
const total = computed(() => Object.values(props.classes).reduce((a, b) => a + b, 0) || 1);
const colors: Record<string, string> = { sangat_aktif: '#12814B', aktif: '#0089C9', kurang_aktif: '#FDB913', login_saja: '#C9A227', tidak_aktif: '#D0643A', dormant: '#A32626', belum_login: '#8A97AD', belum_sinkron: '#5F6F88' };
</script>
<template>
  <div>
    <div class="stack"><i v-for="(n, k) in classes" :key="k" :style="{ width: (n / total * 100) + '%', background: colors[k] }" :title="label('activity', String(k)) + ': ' + n" /></div>
    <ul class="legend"><li v-for="(n, k) in classes" :key="k"><i :style="{ background: colors[k] }" />{{ label('activity', String(k)) }} <b>{{ n }}</b></li></ul>
    <p class="hint">Klasifikasi 30 hari dari aktivitas bermakna. Login tidak sama dengan hasil belajar; perangkat offline tidak dianggap tidak aktif.</p>
  </div>
</template>
