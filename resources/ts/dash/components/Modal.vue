<script setup lang="ts">
defineProps<{ title: string; wide?: boolean }>();
defineEmits<{ (e: 'close'): void }>();
</script>
<template>
  <div class="modal" @click.self="$emit('close')">
    <div class="modal-box" :class="{ wide }">
      <div class="row between"><h3 style="margin:0">{{ title }}</h3><button class="btn ghost sm" @click="$emit('close')" aria-label="Tutup">✕</button></div>
      <div class="gap-top"><slot /></div>
      <div v-if="$slots.foot" class="row end gap-top"><slot name="foot" /></div>
    </div>
  </div>
</template>
