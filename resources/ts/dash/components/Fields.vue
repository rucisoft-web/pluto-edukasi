<script setup lang="ts">
/** Formulir berbasis spesifikasi field. */
export interface Field { k: string; l: string; t?: 'text' | 'number' | 'date' | 'datetime' | 'select' | 'textarea' | 'check' | 'email' | 'password' | 'file' | 'multi'; o?: { v: any; l: string }[]; req?: boolean; hint?: string; ph?: string; half?: boolean; step?: string }
const props = defineProps<{ fields: Field[]; model: Record<string, any> }>();
function onFile(k: string, e: Event) { props.model[k] = (e.target as HTMLInputElement).files?.[0] || null; }
function toggle(k: string, v: any) {
  const a: any[] = Array.isArray(props.model[k]) ? props.model[k] : (props.model[k] = []);
  const i = a.indexOf(v); i >= 0 ? a.splice(i, 1) : a.push(v);
}
</script>
<template>
  <div class="fgrid">
    <label v-for="f in fields" :key="f.k" class="field" :class="{ half: f.half, full: f.t === 'textarea' || f.t === 'multi' }">
      <span>{{ f.l }}<b v-if="f.req" style="color:#B33"> *</b></span>
      <select v-if="f.t === 'select'" v-model="model[f.k]"><option :value="null">—</option><option v-for="o in f.o" :key="String(o.v)" :value="o.v">{{ o.l }}</option></select>
      <textarea v-else-if="f.t === 'textarea'" v-model="model[f.k]" rows="3" :placeholder="f.ph" />
      <span v-else-if="f.t === 'check'" class="row"><input type="checkbox" v-model="model[f.k]" /> <span class="small">{{ f.hint }}</span></span>
      <input v-else-if="f.t === 'file'" type="file" @change="onFile(f.k, $event)" />
      <span v-else-if="f.t === 'multi'" class="chips"><label v-for="o in f.o" :key="String(o.v)" class="pill" style="cursor:pointer"><input type="checkbox" :checked="(model[f.k] || []).includes(o.v)" @change="toggle(f.k, o.v)" /> {{ o.l }}</label></span>
      <input v-else :type="f.t === 'datetime' ? 'datetime-local' : (f.t || 'text')" v-model="model[f.k]" :placeholder="f.ph" :step="f.step" />
      <small v-if="f.hint && f.t !== 'check'" class="hint">{{ f.hint }}</small>
    </label>
  </div>
</template>
