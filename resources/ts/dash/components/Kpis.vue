<script setup lang="ts">
defineProps<{ kpis: any[] }>();
const val = (k: any) => (k.na ? 'N/A' : String(k.value).replace('.', ',') + (k.unit === '%' ? '%' : ' ' + k.unit));
</script>
<template>
  <div class="kpis">
    <div v-for="k in kpis" :key="k.code" class="kpi" :class="k.na ? 'na' : k.met === true ? 'met' : k.met === false ? 'miss' : ''">
      <span class="kpi-n">{{ k.name }}</span>
      <b>{{ val(k) }}</b>
      <span class="kpi-f" :title="(k.numerator_label || '') + ' ÷ ' + (k.denominator_label || '')">{{ k.na ? 'Penyebut 0 / belum jatuh tempo' : (k.unit === '%' ? (k.numerator ?? '-') + ' dari ' + (k.denominator ?? '-') : 'dari ' + (k.denominator ?? 0) + ' pasangan') }}</span>
      <span v-if="k.target !== null && k.target !== undefined" class="kpi-t">Target {{ k.target }}{{ k.unit === '%' ? '%' : '' }}</span>
    </div>
  </div>
</template>
