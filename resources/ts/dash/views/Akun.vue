<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post, put, del } from '@/api';
import { session } from '../session';
import { tgl, since } from '../fmt';
import { act } from '../list';
import { confirmBox } from '../ui';
const u = session.me!.user;
const pw = reactive({ current: '', password: '', password_confirmation: '' });
const tokens = ref<any[]>([]); const inbox = ref<any[]>([]); const tk = reactive({ name: '', days: 90 }); const shown = ref<string | null>(null);
async function load() { tokens.value = (await get('me/tokens')).data; inbox.value = (await get('inbox')).data; }
async function savePw() { if (await act(() => put('me/password', pw), 'Kata sandi diganti. Sesi di perangkat lain dicabut.')) Object.assign(pw, { current: '', password: '', password_confirmation: '' }); }
async function mk() { const r: any = await act(() => post('me/tokens', tk), 'Token dibuat.'); if (r) { shown.value = r.token; tk.name = ''; load(); } }
async function rm(t: any) { if (await confirmBox('Cabut token', t.name, 'Cabut', true)) { if (await act(() => del('me/tokens/' + t.id), 'Token dicabut.')) load(); } }
async function readAll() { await act(() => post('inbox/read-all', {})); load(); }
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Akun & keamanan</h1><p class="muted">{{ u.name }} · {{ u.email }} · {{ u.role_label }}</p></div></div>
  <div class="grid2">
    <div class="card"><h3>Profil</h3><dl class="dl"><dt>Nama</dt><dd>{{ u.name }}</dd><dt>Email</dt><dd>{{ u.email }}</dd><dt>Peran</dt><dd>{{ u.role_label }}</dd><dt>Organisasi</dt><dd>{{ u.organization || '-' }}</dd><dt>MFA</dt><dd>{{ u.mfa ? 'Aktif (aplikasi autentikator)' : 'Belum aktif' }}</dd></dl>
      <div v-if="session.me!.scope?.rows?.length" class="gap-top"><h4>Scope akses</h4><div v-for="(r, i) in session.me!.scope.rows" :key="i" class="small">• {{ r.text }} <i class="muted">({{ r.perm }})</i></div></div></div>
    <div class="card"><h3>Ganti kata sandi</h3><label class="field"><span>Kata sandi saat ini</span><input v-model="pw.current" type="password" autocomplete="current-password" /></label><label class="field"><span>Kata sandi baru (min. 10 karakter)</span><input v-model="pw.password" type="password" autocomplete="new-password" /></label><label class="field"><span>Ulangi</span><input v-model="pw.password_confirmation" type="password" autocomplete="new-password" /></label><div class="row end"><button class="btn primary" :disabled="!pw.current || pw.password.length < 10" @click="savePw">Simpan</button></div></div>
  </div>
  <div class="card gap-top"><h3>Token API pribadi</h3><p class="small muted">Untuk aplikasi seluler atau integrasi yang memakai akun Anda. Token mewarisi scope akses Anda.</p>
    <div class="row"><input v-model="tk.name" placeholder="Nama token" style="flex:1" /><select v-model.number="tk.days"><option :value="30">30 hari</option><option :value="90">90 hari</option><option :value="365">1 tahun</option></select><button class="btn" :disabled="!tk.name" @click="mk">Buat</button></div>
    <div v-if="shown" class="notice gap-top"><b>Salin sekarang:</b> <span class="mono" style="word-break:break-all">{{ shown }}</span></div>
    <table class="tbl gap-top"><tr v-for="t in tokens" :key="t.id" :class="{ dim: t.revoked_at }"><td>{{ t.name }}</td><td class="small">dibuat {{ tgl(t.created_at) }} · berlaku s.d. {{ tgl(t.expires_at) }}</td><td class="small">{{ t.last_used_at ? 'dipakai ' + since(t.last_used_at) : 'belum dipakai' }}</td><td class="right"><button v-if="!t.revoked_at" class="btn sm ghost" @click="rm(t)">Cabut</button></td></tr><tr v-if="!tokens.length"><td class="muted">Belum ada token.</td></tr></table></div>
  <div class="card gap-top"><div class="row between"><h3>Kotak masuk</h3><button v-if="inbox.some((m) => !m.read_at)" class="btn sm ghost" @click="readAll">Tandai semua dibaca</button></div>
    <div v-for="m in inbox" :key="m.id" class="msg" :class="{ dim: m.read_at }"><b>{{ m.title }}</b> <span class="small muted">{{ since(m.created_at) }}</span><div class="small">{{ m.body }}</div><a v-if="m.link" :href="m.link" class="small">Buka</a></div>
    <p v-if="!inbox.length" class="muted small">Tidak ada pemberitahuan.</p></div>
</template>
