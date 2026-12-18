<script setup lang="ts">
export interface Col { k: string; l: string; f?: (r: any) => any; cls?: string }
defineProps<{ cols: Col[]; rows: any[] | null; empty?: string; rowClass?: (r: any) => string }>();
const val = (r: any, k: string) => k.split('.').reduce((o, p) => (o == null ? o : o[p]), r);
</script>
<template>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th v-for="c in cols" :key="c.k" :class="c.cls">{{ c.l }}</th><th v-if="$slots.actions"></th></tr></thead>
      <tbody>
        <tr v-if="rows === null"><td :colspan="cols.length + 1" class="muted">Memuat…</td></tr>
        <tr v-else-if="!rows.length"><td :colspan="cols.length + 1" class="muted">{{ empty || 'Belum ada data.' }}</td></tr>
        <tr v-for="(r, i) in rows || []" :key="r.id ?? i" :class="rowClass ? rowClass(r) : ''">
          <td v-for="c in cols" :key="c.k" :class="c.cls"><slot :name="'c-' + c.k" :r="r">{{ c.f ? c.f(r) : (val(r, c.k) ?? '-') }}</slot></td>
          <td v-if="$slots.actions" class="nowrap right"><slot name="actions" :r="r" /></td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
