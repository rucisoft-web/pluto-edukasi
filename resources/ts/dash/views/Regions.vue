<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { can } from '../session';
import ImportBox from '../components/ImportBox.vue';
const trail = ref<any[]>([]); const rows = ref<any[] | null>(null);
const imp = ref(false); const ver = ref('Kemendagri ' + new Date().getFullYear());
async function open(r?: any) {
  if (r) { const i = trail.value.findIndex((x) => x.id === r.id); trail.value = i >= 0 ? trail.value.slice(0, i + 1) : [...trail.value, r]; } else trail.value = [];
  rows.value = null; rows.value = (await get('regions' + (r ? '?parent_id=' + r.id : ''))).data;
}
onMounted(() => open());
</script>
<template>
  <div class="head"><div><h1>Wilayah</h1><p class="muted">Hierarki provinsi › kabupaten/kota › kecamatan › desa dengan kode resmi dan versi sumber.</p></div><button v-if="can('master.edit')" class="btn sm" @click="imp = true">⬆ Impor wilayah</button></div>
  <div class="toolbar"><button class="link" @click="open()">Indonesia</button><template v-for="t in trail" :key="t.id"> › <button class="link" @click="open(t)">{{ t.name }}</button></template></div>
  <table class="tbl"><thead><tr><th>Kode</th><th>Nama</th><th>Tipe</th><th>Sumber</th><th class="num">Turunan</th></tr></thead><tbody>
    <tr v-for="r in rows || []" :key="r.id"><td class="mono">{{ r.code }}</td><td><button v-if="r.children_count" class="link" @click="open(r)">{{ r.name }}</button><span v-else>{{ r.name }}</span></td><td>{{ r.type }}</td><td class="small">{{ r.source_version }}</td><td class="num">{{ r.children_count }}</td></tr>
  </tbody></table>
  <ImportBox v-if="imp" url="regions/import" title="Impor wilayah" :extra="{ source_version: ver }" hint="Kolom: kode, nama, tipe (provinsi/kabupaten/kota/kecamatan/desa), kode_induk. Kode turunan harus diawali kode induk." @close="imp = false" @done="imp = false; open()">
    <label class="field gap-top"><span>Versi sumber</span><input v-model="ver" /></label>
  </ImportBox>
</template>
