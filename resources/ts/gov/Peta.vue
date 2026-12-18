<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get } from '@/api';
import { session } from '../dash/session';
import { qs, since } from '../dash/fmt';
import MapView from '../dash/components/MapView.vue';
const router = useRouter();
const d = ref<any>(null); const sel = ref<any>(null);
const f = reactive<any>({ layer: 'aktivitas', level: null, bbox: '', zoom: 10 });
const LAYERS = [{ v: 'peserta', l: 'Peserta workshop' }, { v: 'aktivitas', l: 'Aktivitas guru 30 hari' }, { v: 'materi', l: 'Produktivitas materi' }, { v: 'ifp', l: 'Pemanfaatan IFP' }, { v: 'pembinaan', l: 'Perlu pembinaan' }];
let t: any;
async function load() { d.value = await get('gov/maps' + qs(f)); }
function moved(v: { bbox: string; zoom: number }) { f.bbox = v.bbox; f.zoom = v.zoom; clearTimeout(t); t = setTimeout(load, 300); }
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Peta sekolah</h1><p class="muted">Titik dikelompokkan saat diperkecil. Warna: proporsi guru berakses yang aktif 30 hari terakhir. Sekolah tanpa koordinat terverifikasi tidak ditampilkan.</p></div></div>
  <div class="toolbar"><select v-model="f.layer" @change="load"><option v-for="l in LAYERS" :key="l.v" :value="l.v">{{ l.l }}</option></select><select v-model="f.level" @change="load"><option :value="null">Semua jenjang</option><option v-for="(t2, k) in session.me!.labels.levels" :key="k" :value="k">{{ t2 }}</option></select><span class="spacer" /><span v-if="d" class="small muted">{{ d.unmapped }} sekolah belum terpetakan · data {{ since(d.generated_at) }}</span></div>
  <div class="legend small"><span><i style="background:#12814B" /> ≥75%</span><span><i style="background:#FDB913" /> 50–74%</span><span><i style="background:#C0392B" /> &lt;50%</span><span><i style="background:#8A97AD" /> belum ada data</span></div>
  <div class="map-wrap">
    <MapView v-if="d" :points="d.points" :clusters="d.clusters" :maps-key="session.me!.config.maps_key" height="600px" @moved="moved" @select="sel = $event" />
    <aside v-if="sel" class="map-side card">
      <div class="row between"><b>{{ sel.name }}</b><button class="btn ghost sm" @click="sel = null">✕</button></div>
      <div class="small muted">{{ sel.npsn }} · {{ (sel.level || '').toUpperCase() }} · {{ sel.kecamatan }}</div>
      <dl class="dl small gap-top"><dt>Peserta</dt><dd>{{ sel.participants }}</dd><dt>Aktif 30 hari</dt><dd>{{ sel.active_30 }} ({{ sel.active_pct ?? '-' }}%)</dd><dt>Materi</dt><dd>{{ sel.contents }}</dd><dt>IFP</dt><dd>{{ sel.ifp }}</dd><dt>Sinkron terakhir</dt><dd>{{ sel.last_sync ? since(sel.last_sync) : '-' }}</dd></dl>
      <button class="btn sm primary gap-top" @click="router.push('/sekolah/' + sel.id)">Profil sekolah</button>
    </aside>
  </div>
</template>
