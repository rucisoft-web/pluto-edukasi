<script setup lang="ts">
import { post } from '@/api';
import { tgl } from '../fmt';
import { act } from '../list';
import { confirmBox } from '../ui';
const props = defineProps<{ type: 'produk' | 'post'; id: number; rows: any[]; canEdit: boolean }>();
const emit = defineEmits<{ (e: 'restored'): void }>();
async function restore(r: any) {
  if (!(await confirmBox('Pulihkan revisi', `Isi akan dikembalikan ke versi ${tgl(r.created_at, true)}. Status terbit/draf saat ini tidak berubah, dan versi sekarang tetap tersimpan di riwayat.`, 'Pulihkan'))) return;
  if (await act(() => post(`cms/${props.type}/${props.id}/revisions/${r.id}/restore`), 'Revisi dipulihkan.')) emit('restored');
}
</script>
<template>
  <div class="card">
    <h3>Riwayat revisi</h3>
    <p v-if="!rows.length" class="small muted">Belum ada revisi.</p>
    <ul class="revs">
      <li v-for="(r, i) in rows" :key="r.id">
        <div><b>{{ r.note }}</b><span class="small muted">{{ tgl(r.created_at, true) }} · {{ r.user || 'sistem' }}</span></div>
        <span v-if="i === 0" class="pill ok">terkini</span>
        <button v-else-if="canEdit" class="btn sm ghost" @click="restore(r)">Pulihkan</button>
      </li>
    </ul>
  </div>
</template>
