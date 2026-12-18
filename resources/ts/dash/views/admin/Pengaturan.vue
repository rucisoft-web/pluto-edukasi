<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, put } from '@/api';
import { label } from '../../session';
import { act } from '../../list';
const s = ref<any>(null);
async function load() { s.value = await get('admin/settings'); }
async function save(key: string) { if (await act(() => put('admin/settings/' + key, { value: s.value[key] }), 'Pengaturan disimpan. Perubahan berlaku pada perhitungan berikutnya dan tercatat di audit.')) load(); }
const H: Record<string, string> = { pass_policy: 'Kriteria kelulusan workshop', activity: 'Klasifikasi aktivitas guru', alert_rules: 'Aturan alert' };
const LB: Record<string, string> = { attendance_pct: 'Kehadiran minimal (%)', post_min: 'Nilai post-test minimal', min_tasks: 'Tugas minimal', microteaching: 'Wajib microteaching', microteaching_min: 'Nilai microteaching minimal', very_active_days: 'Hari aktif → sangat aktif', active_days: 'Hari aktif → aktif', low_days: 'Hari aktif → kurang aktif', dormant_days: 'Tanpa aktivitas → dormant (hari)', window_days: 'Jendela (hari)', escalate_after_days: 'Eskalasi setelah (hari)', on: 'Aktif', days: 'Ambang (hari)', hours: 'Ambang (jam)', cooldown_days: 'Jeda alert berulang (hari)' };
const isObj = (v: any) => v && typeof v === 'object' && !Array.isArray(v);
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Pengaturan</h1><p class="muted">Parameter kebijakan yang dipakai perhitungan kelulusan, klasifikasi aktivitas, dan alert.</p></div></div>
  <template v-if="s">
    <div v-for="key in ['pass_policy', 'activity', 'alert_rules']" :key="key" class="card gap-bottom">
      <div class="row between"><h3>{{ H[key] }}</h3><button class="btn sm primary" @click="save(key)">Simpan</button></div>
      <div class="fgrid">
        <template v-for="(v, k) in s[key]" :key="k">
          <div v-if="isObj(v)" class="field full"><span><b>{{ label('rules', String(k)) }}</b></span>
            <div class="row wrap"><label v-for="(vv, kk) in v" :key="kk" class="row small">{{ LB[kk] || kk }}
              <input v-if="typeof vv === 'boolean'" type="checkbox" v-model="s[key][k][kk]" />
              <input v-else-if="Array.isArray(vv)" :value="vv.join(',')" style="width:110px" @change="s[key][k][kk] = ($event.target as HTMLInputElement).value.split(',').map((x) => +x.trim()).filter(Boolean)" />
              <input v-else type="number" v-model.number="s[key][k][kk]" style="width:80px" /></label></div></div>
          <label v-else class="field half"><span>{{ LB[k] || k }}</span><input v-if="typeof v === 'boolean'" type="checkbox" v-model="s[key][k]" /><input v-else type="number" v-model.number="s[key][k]" /></label>
        </template>
      </div>
    </div>
  </template>
</template>
