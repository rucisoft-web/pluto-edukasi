<script setup lang="ts">
defineProps<{ meta: { total: number; page: number; last_page: number } | null }>();
defineEmits<{ (e: 'go', p: number): void }>();
</script>
<template>
  <div v-if="meta && meta.last_page > 1" class="pager">
    <button class="btn sm" :disabled="meta.page <= 1" @click="$emit('go', meta.page - 1)">‹ Sebelumnya</button>
    <span class="small muted" style="align-self:center">Halaman {{ meta.page }} / {{ meta.last_page }} · {{ meta.total.toLocaleString('id-ID') }} data</span>
    <button class="btn sm" :disabled="meta.page >= meta.last_page" @click="$emit('go', meta.page + 1)">Berikutnya ›</button>
  </div>
  <div v-else-if="meta" class="small muted" style="margin-top:6px">{{ meta.total.toLocaleString('id-ID') }} data</div>
</template>
