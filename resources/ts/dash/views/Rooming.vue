<script setup lang="ts">
import { useRoute } from 'vue-router';
import RoomingPanel from '../components/RoomingPanel.vue';
const id = Number(useRoute().params.id);
</script>
<template>
  <RouterLink to="/" class="back">‹ Kembali</RouterLink>
  <h1>Rooming list</h1>
  <RoomingPanel :id="id" />
</template>
