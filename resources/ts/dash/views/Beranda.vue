<script setup lang="ts">
import { defineAsyncComponent } from 'vue';
import { session } from '../session';
const k = session.me!.user.kind;
const C = defineAsyncComponent(() => (k === 'guru' ? import('./GuruHome.vue') : k === 'eo' ? import('./EoHome.vue') : import('./Dashboard.vue')));
</script>
<template><C /></template>
