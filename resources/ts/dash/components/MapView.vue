<script setup lang="ts">
/**
 * Peta sekolah. Memakai Google Maps bila kunci browser tersedia (GIS-01), selain itu OpenStreetMap (Leaflet).
 * Titik sekolah tanpa koordinat terverifikasi TIDAK pernah ditaruh di titik tengah kecamatan (GIS-03).
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const props = defineProps<{ points: any[]; clusters?: any[]; mapsKey?: string | null; center?: [number, number]; zoom?: number; height?: string; pick?: boolean }>();
const emit = defineEmits<{ (e: 'select', p: any): void; (e: 'moved', v: { bbox: string; zoom: number }): void; (e: 'pick', v: { lat: number; lng: number }): void }>();
const el = ref<HTMLDivElement>();
let lmap: L.Map | null = null;
let layer: L.LayerGroup | null = null;
let gmap: any = null;
let gmarks: any[] = [];
const provider = ref<'google' | 'osm'>('osm');

function tip(p: any) {
  return `<b>${esc(p.name)}</b><br>${esc(p.npsn || '')} · ${esc((p.level || '').toUpperCase())} · ${esc(p.kecamatan || '')}<br>Peserta ${p.participants ?? 0} · aktif 30 hr ${p.active_30 ?? 0}${p.ifp !== undefined ? ' · IFP ' + p.ifp : ''}`;
}
const COL: Record<string, string> = { hijau: '#12814B', kuning: '#FDB913', merah: '#C0392B', abu: '#8A97AD', biru: '#0A6CC2' };
const col = (c: string) => COL[c] || c || '#0A6CC2';
function esc(s: string) { return String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' } as any)[c]); }

function drawOsm() {
  if (!lmap) return;
  layer?.clearLayers();
  for (const c of props.clusters || []) {
    const m = L.marker([c.lat, c.lng], { icon: L.divIcon({ className: 'mcl', html: `<span style="background:${col(c.color)}">${c.count}</span>`, iconSize: [38, 38] }) });
    m.on('click', () => lmap!.setView([c.lat, c.lng], Math.min(18, lmap!.getZoom() + 2)));
    layer!.addLayer(m);
  }
  for (const p of props.points) {
    if (p.lat == null || p.lng == null) continue;
    const m = L.circleMarker([p.lat, p.lng], { radius: 8, color: '#fff', weight: 2, fillColor: col(p.color), fillOpacity: 0.95 });
    m.bindTooltip(tip(p));
    m.on('click', () => emit('select', p));
    layer!.addLayer(m);
  }
}
function drawGoogle() {
  const g = (window as any).google;
  if (!gmap || !g) return;
  gmarks.forEach((m) => m.setMap(null));
  gmarks = [];
  for (const c of props.clusters || []) {
    const m = new g.maps.Marker({ position: { lat: c.lat, lng: c.lng }, map: gmap, label: { text: String(c.count), color: '#fff', fontWeight: '700' }, icon: { path: g.maps.SymbolPath.CIRCLE, scale: 18, fillColor: col(c.color), fillOpacity: 0.9, strokeColor: '#fff', strokeWeight: 2 } });
    m.addListener('click', () => { gmap.setCenter({ lat: c.lat, lng: c.lng }); gmap.setZoom(gmap.getZoom() + 2); });
    gmarks.push(m);
  }
  const iw = new g.maps.InfoWindow();
  for (const p of props.points) {
    if (p.lat == null) continue;
    const m = new g.maps.Marker({ position: { lat: Number(p.lat), lng: Number(p.lng) }, map: gmap, title: p.name, icon: { path: g.maps.SymbolPath.CIRCLE, scale: 8, fillColor: col(p.color), fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2 } });
    m.addListener('mouseover', () => { iw.setContent(tip(p)); iw.open(gmap, m); });
    m.addListener('click', () => emit('select', p));
    gmarks.push(m);
  }
}
function emitMoved() {
  if (lmap) {
    const b = lmap.getBounds();
    emit('moved', { bbox: [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].map((x) => x.toFixed(5)).join(','), zoom: lmap.getZoom() });
  } else if (gmap?.getBounds()) {
    const b = gmap.getBounds(); const sw = b.getSouthWest(); const ne = b.getNorthEast();
    emit('moved', { bbox: [sw.lng(), sw.lat(), ne.lng(), ne.lat()].map((x: number) => x.toFixed(5)).join(','), zoom: gmap.getZoom() });
  }
}
function loadGoogle(key: string): Promise<void> {
  return new Promise((res, rej) => {
    if ((window as any).google?.maps) return res();
    const s = document.createElement('script');
    s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&loading=async&callback=__hubMap';
    (window as any).__hubMap = () => res();
    s.onerror = () => rej(new Error('Google Maps gagal dimuat'));
    document.head.appendChild(s);
  });
}
onMounted(async () => {
  const center = props.center || [-7.03, 107.6];
  const zoom = props.zoom || 10;
  if (props.mapsKey) {
    try {
      await loadGoogle(props.mapsKey);
      const g = (window as any).google;
      provider.value = 'google';
      gmap = new g.maps.Map(el.value, { center: { lat: center[0], lng: center[1] }, zoom, mapTypeControl: false, streetViewControl: false });
      gmap.addListener('idle', emitMoved);
      if (props.pick) gmap.addListener('click', (e: any) => emit('pick', { lat: e.latLng.lat(), lng: e.latLng.lng() }));
      drawGoogle();
      return;
    } catch { provider.value = 'osm'; }
  }
  lmap = L.map(el.value!, { zoomControl: true }).setView(center, zoom);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(lmap);
  layer = L.layerGroup().addTo(lmap);
  lmap.on('moveend', emitMoved);
  if (props.pick) lmap.on('click', (e: L.LeafletMouseEvent) => emit('pick', { lat: e.latlng.lat, lng: e.latlng.lng }));
  drawOsm();
  setTimeout(() => { lmap?.invalidateSize(); emitMoved(); }, 50);
});
watch(() => [props.points, props.clusters], () => (provider.value === 'google' ? drawGoogle() : drawOsm()), { deep: false });
onBeforeUnmount(() => { lmap?.remove(); lmap = null; });
defineExpose({ provider });
</script>
<template>
  <div class="mapwrap">
    <div ref="el" class="map" :style="{ height: height || '520px' }"></div>
    <div class="map-legend small">
      <span><i style="background:#12814B" /> ≥ 75% guru beraktivitas</span><span><i style="background:#FDB913" /> 50–74%</span><span><i style="background:#C0392B" /> &lt; 50%</span><span><i style="background:#8A97AD" /> belum ada data</span>
      <span class="muted">· {{ provider === 'google' ? 'Google Maps' : 'OpenStreetMap' }}</span>
    </div>
  </div>
</template>
