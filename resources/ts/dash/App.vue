<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { session, can } from './session';
import { ui, prompt } from './ui';

const props = defineProps<{ portal?: 'app' | 'gov' }>();
const route = useRoute();
const open = ref(false);
watch(() => route.fullPath, () => (open.value = false));
const u = computed(() => session.me!.user);
const c = computed(() => session.me!.counts || {});
type Item = { to: string; t: string; ic: string; cnt?: number };
const groups = computed<{ h: string; items: Item[] }[]>(() => {
  const x = u.value;
  const g: { h: string; items: Item[] }[] = [];
  if (props.portal === 'gov') {
    const s = session.me!.scope;
    g.push({ h: 'Pemantauan', items: [{ to: '/', t: 'Ringkasan', ic: '📊' }, { to: '/peta', t: 'Peta sekolah', ic: '🗺️' }, { to: '/sekolah', t: 'Sekolah', ic: '🏫' }, ...(s.detail ? [{ to: '/guru', t: 'Guru', ic: '👩‍🏫' }] : [])] });
    g.push({ h: 'Tindakan', items: [...(s.followup ? [{ to: '/tindak-lanjut', t: 'Tindak lanjut', ic: '✅', cnt: c.value.tasks }] : []), { to: '/laporan', t: 'Laporan', ic: '📄' }] });
    g.push({ h: 'Akun', items: [{ to: '/akun', t: 'Akun & akses', ic: '👤' }] });
    return g;
  }
  if (x.kind === 'guru') {
    g.push({ h: 'Portal Guru', items: [{ to: '/', t: 'Beranda', ic: '🏠' }, { to: '/tiket', t: 'Bantuan', ic: '💬' }, { to: '/akun', t: 'Akun', ic: '👤' }] });
    return g;
  }
  if (x.kind === 'eo') {
    g.push({ h: 'Event Organizer', items: [{ to: '/', t: 'Workshop ditangani', ic: '🗓️' }, { to: '/akun', t: 'Akun', ic: '👤' }] });
    return g;
  }
  g.push({ h: 'Utama', items: [{ to: '/', t: 'Beranda', ic: '🏠' }] });
  const p: Item[] = [];
  if (can('workshop.view')) p.push({ to: '/program', t: 'Program', ic: '🎯' }, { to: '/workshop', t: 'Workshop', ic: '🗓️' });
  if (can('participant.edit')) p.push({ to: '/verifikasi', t: 'Antrean verifikasi', ic: '🧾', cnt: c.value.verifikasi });
  if (p.length) g.push({ h: 'Program', items: p });
  const m: Item[] = [];
  if (can('master.view')) m.push({ to: '/sekolah', t: 'Sekolah', ic: '🏫' }, { to: '/guru', t: 'Guru', ic: '👩‍🏫' }, { to: '/wilayah', t: 'Wilayah', ic: '🧭' }, { to: '/organisasi', t: 'Organisasi', ic: '🏢' });
  if (can('gis.view')) m.push({ to: '/peta', t: 'Peta sekolah', ic: '🗺️' });
  if (m.length) g.push({ h: 'Data induk', items: m });
  const a: Item[] = [];
  if (can('activity.view')) a.push({ to: '/aktivitas', t: 'Aktivitas & sinkron', ic: '📈' }, { to: '/perangkat', t: 'Perangkat & IFP', ic: '🖥️' });
  if (can('content.view')) a.push({ to: '/materi', t: 'Materi', ic: '📚' });
  if (a.length) g.push({ h: 'Pemanfaatan', items: a });
  const b: Item[] = [];
  if (can('membership.view')) b.push({ to: '/paket', t: 'Paket layanan', ic: '📦' }, { to: '/kontrak', t: 'Kontrak & seat', ic: '🎫' });
  if (can('billing.view')) b.push({ to: '/tagihan', t: 'Invoice', ic: '💳' }, { to: '/pembayaran', t: 'Pembayaran', ic: '🏦', cnt: c.value.payments });
  if (b.length) g.push({ h: 'Layanan & tagihan', items: b });
  const r: Item[] = [];
  if (can('crm.view')) r.push({ to: '/alert', t: 'Alert', ic: '🔔', cnt: c.value.alerts }, { to: '/tugas', t: 'Tugas tindak lanjut', ic: '✅', cnt: c.value.tasks });
  if (can('support.view')) r.push({ to: '/tiket', t: 'Tiket dukungan', ic: '💬', cnt: c.value.tickets });
  if (can('report.view')) r.push({ to: '/laporan', t: 'Laporan', ic: '📄' });
  if (r.length) g.push({ h: 'Pendampingan', items: r });
  const ad: Item[] = [];
  const cm: Item[] = [];
  if (can('cms.view')) cm.push({ to: '/cms', t: 'Ringkasan situs', ic: '🌐' }, { to: '/cms/produk', t: 'Halaman produk', ic: '🧩' }, { to: '/cms/berita', t: 'Berita', ic: '📰' }, { to: '/cms/laporan', t: 'Laporan workshop', ic: '📸' }, { to: '/cms/halaman', t: 'Halaman informasi', ic: '📄' }, { to: '/cms/media', t: 'Pustaka gambar', ic: '🖼️' });
  if (can('cms.inquiry')) cm.push({ to: '/cms/pesan', t: 'Pesan masuk', ic: '✉️', cnt: c.value.inquiries });
  if (cm.length) g.push({ h: 'Situs & CMS', items: cm });
  if (can('admin.users')) ad.push({ to: '/admin/pengguna', t: 'Pengguna internal', ic: '👥' }, { to: '/admin/pejabat', t: 'Pejabat & scope', ic: '🏛️' }, { to: '/admin/perjanjian', t: 'Perjanjian data', ic: '📜' });
  if (can('integration.manage')) ad.push({ to: '/admin/integrasi', t: 'Integrasi', ic: '🔌' });
  if (can('admin.settings')) ad.push({ to: '/admin/pengaturan', t: 'Pengaturan', ic: '⚙️' });
  if (can('audit.view')) ad.push({ to: '/admin/audit', t: 'Jejak audit', ic: '🧾' });
  if (ad.length) g.push({ h: 'Administrasi', items: ad });
  g.push({ h: 'Akun', items: [{ to: '/akun', t: 'Akun & keamanan', ic: '👤' }] });
  return g;
});
const PERM: Record<string, string> = { aggregate: 'agregat', detail: 'detail guru', followup: 'tindak lanjut', export: 'ekspor' };
const isOn = (to: string) => (to === '/' || to === '/cms' ? route.path === to : route.path === to || route.path.startsWith(to + '/'));
function csrf() { return (document.querySelector('meta[name=csrf-token]') as HTMLMetaElement)?.content || ''; }
function okPrompt() { const b = prompt.box!; if (b.value.trim().length < b.min) return; b.resolve(b.value.trim()); prompt.box = null; }
function cancelPrompt() { prompt.box?.resolve(null); prompt.box = null; }
function answer(v: boolean) { ui.confirm?.resolve(v); ui.confirm = null; }
</script>

<template>
  <div class="app" :class="portal === 'gov' ? 'gov' : ''">
    <header class="topnav">
      <button class="btn ghost-light sm menu-btn" @click="open = !open" aria-label="Menu">☰</button>
      <RouterLink to="/" class="brand"><img src="/pluto-icon.svg" alt="" width="28" height="28" /><span class="bt">PLUTO EDUKASI<small>{{ portal === 'gov' ? 'Government Portal' : u.kind === 'guru' ? 'Portal Guru' : u.kind === 'eo' ? 'Portal Event Organizer' : 'Pusat kendali program' }}</small></span></RouterLink>
      <span class="spacer" />
      <a v-if="portal !== 'gov' && u.kind === 'internal'" href="/pemerintah" class="navlink small" title="Lihat tampilan pejabat">🏛️ Government Portal</a>
      <RouterLink to="/akun" class="who">{{ u.name }} <span class="small">· {{ u.role_label }}</span></RouterLink>
      <form method="post" action="/keluar"><input type="hidden" name="_token" :value="csrf()" /><button class="btn ghost-light sm">Keluar</button></form>
    </header>
    <div class="shell">
      <aside class="side" :class="{ open }">
        <template v-for="g in groups" :key="g.h">
          <h6>{{ g.h }}</h6>
          <RouterLink v-for="i in g.items" :key="i.to" :to="i.to" :class="{ on: isOn(i.to) }"><span class="ic">{{ i.ic }}</span>{{ i.t }}<span v-if="i.cnt" class="cnt">{{ i.cnt }}</span></RouterLink>
        </template>
        <div v-if="portal === 'gov'" class="scope-box small">
          <b>Scope akses Anda</b>
          <div v-for="(r, i) in session.me!.scope.rows" :key="i">• {{ r.text }} <i class="muted">({{ PERM[r.perm] || r.perm }})</i></div>
        </div>
      </aside>
      <main class="page"><RouterView :key="route.fullPath" /></main>
    </div>
    <footer class="foot">Pluto Edukasi · PT SEN · Studio · Player · Kelas · Marketplace · Bimbel</footer>

    <div class="toasts"><div v-for="t in ui.toasts" :key="t.id" class="toast" :class="t.kind">{{ t.text }}</div></div>
    <div v-if="ui.confirm" class="modal" @click.self="answer(false)">
      <div class="modal-box">
        <h3>{{ ui.confirm.title }}</h3>
        <p style="white-space: pre-line">{{ ui.confirm.text }}</p>
        <div class="row end"><button class="btn" @click="answer(false)">Batal</button><button class="btn" :class="ui.confirm.danger ? 'danger' : 'primary'" @click="answer(true)">{{ ui.confirm.ok }}</button></div>
      </div>
    </div>
    <div v-if="prompt.box" class="modal" @click.self="cancelPrompt">
      <div class="modal-box">
        <h3>{{ prompt.box.title }}</h3>
        <p class="muted" style="white-space: pre-line">{{ prompt.box.text }}</p>
        <textarea v-model="prompt.box.value" rows="3" :placeholder="prompt.box.placeholder" />
        <div class="hint">Minimal {{ prompt.box.min }} karakter. Alasan tersimpan di jejak audit.</div>
        <div class="row end gap-top"><button class="btn" @click="cancelPrompt">Batal</button><button class="btn primary" :disabled="prompt.box.value.trim().length < prompt.box.min" @click="okPrompt">{{ prompt.box.ok }}</button></div>
      </div>
    </div>
  </div>
</template>
