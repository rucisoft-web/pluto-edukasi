<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post, put } from '@/api';
import { tgl, since, tone } from '../../fmt';
import { act, useList } from '../../list';
import { confirmBox } from '../../ui';
import Pager from '../../components/Pager.vue';
import Modal from '../../components/Modal.vue';
import Fields from '../../components/Fields.vue';
const L = useList('admin/users', { kind: 'internal,eo', q: '' });
const ROLES = [{ v: 'superadmin', l: 'Super admin' }, { v: 'program', l: 'Pengelola program' }, { v: 'finance', l: 'Keuangan' }, { v: 'support', l: 'Dukungan' }, { v: 'content', l: 'Konten & situs' }, { v: 'analyst', l: 'Analis' }];
const KIND = [{ v: 'internal', l: 'Internal PT SEN' }, { v: 'eo', l: 'Event Organizer' }, { v: 'pemerintah', l: 'Pejabat pemerintah' }];
const ed = ref<any>(null); const orgs = ref<any[]>([]);
async function open(u?: any) {
  if (!orgs.value.length) orgs.value = (await get('organizations')).data;
  ed.value = reactive(u ? { id: u.id, name: u.name, email: u.email, kind: u.kind, role: u.kind === 'internal' ? u.role : null, organization_id: orgs.value.find((o) => o.name === u.organization)?.id ?? null, status: u.status, password: '' } : { name: '', email: '', kind: 'internal', role: 'support', organization_id: null, status: 'aktif', password: '' });
}
async function save() { const u = ed.value; if (await act(() => (u.id ? put('admin/users/' + u.id, u) : post('admin/users', u)), u.status === 'nonaktif' ? 'Pengguna dinonaktifkan; sesi dan token dicabut.' : 'Pengguna disimpan.')) { ed.value = null; L.load(); } }
async function resetMfa(u: any) { if (await confirmBox('Reset MFA', `${u.name} harus mendaftarkan ulang autentikator saat login berikutnya. Sesi aktif dicabut.`, 'Reset', true)) { if (await act(() => post(`admin/users/${u.id}/reset-mfa`, {}), 'MFA direset.')) L.load(); } }
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>Pengguna internal & mitra</h1><p class="muted">Akun staf PT SEN dan Event Organizer. MFA wajib untuk staf internal dan pejabat. Menonaktifkan akun langsung mencabut sesi dan token.</p></div><button class="btn primary" @click="open()">+ Pengguna</button></div>
  <div class="toolbar"><select v-model="L.f.kind" @change="L.load(1)"><option value="internal,eo">Internal & EO</option><option value="internal">Internal</option><option value="eo">Event Organizer</option><option value="pemerintah">Pejabat</option></select><input v-model="L.f.q" placeholder="Cari nama / email" @input="L.search" /></div>
  <table class="tbl"><thead><tr><th>Nama</th><th>Peran</th><th>Organisasi</th><th>MFA</th><th>Login terakhir</th><th>Status</th><th></th></tr></thead><tbody>
    <tr v-for="u in L.rows.value || []" :key="u.id"><td>{{ u.name }}<div class="small muted">{{ u.email }}</div></td><td>{{ u.role_label }}</td><td class="small">{{ u.organization }}</td><td><span class="pill" :class="u.mfa_enabled_at ? 'ok' : 'warn'">{{ u.mfa_enabled_at ? 'aktif sejak ' + tgl(u.mfa_enabled_at) : 'belum' }}</span></td><td class="small">{{ u.last_login_at ? since(u.last_login_at) : '-' }}</td><td><span class="pill" :class="tone(u.status)">{{ u.status }}</span></td>
      <td class="nowrap right"><button class="btn sm ghost" @click="open(u)">Ubah</button> <button v-if="u.mfa_enabled_at" class="btn sm ghost" @click="resetMfa(u)">Reset MFA</button></td></tr>
  </tbody></table>
  <Pager :meta="L.meta.value" @go="L.load" />
  <Modal v-if="ed" :title="ed.id ? 'Ubah pengguna' : 'Pengguna baru'" @close="ed = null">
    <Fields :model="ed" :fields="[{ k: 'name', l: 'Nama', req: true }, { k: 'email', l: 'Email', t: 'email', req: true }, { k: 'kind', l: 'Jenis akun', t: 'select', o: KIND, half: true }, ...(ed.kind === 'internal' ? [{ k: 'role', l: 'Peran', t: 'select' as const, o: ROLES, half: true }] : []), { k: 'organization_id', l: 'Organisasi', t: 'select', o: orgs.map((o) => ({ v: o.id, l: o.name })), hint: ed.kind === 'eo' ? 'Wajib: perusahaan EO yang menangani workshop' : '' }, { k: 'status', l: 'Status', t: 'select', o: [{ v: 'aktif', l: 'Aktif' }, { v: 'nonaktif', l: 'Nonaktif' }], half: true }, { k: 'password', l: ed.id ? 'Kata sandi baru (opsional)' : 'Kata sandi awal', t: 'password', hint: 'Minimal 10 karakter', half: true }]" />
    <p v-if="ed.kind === 'pemerintah'" class="small muted">Setelah akun dibuat, tetapkan jabatan dan scope di menu Pejabat & scope.</p>
    <template #foot><button class="btn" @click="ed = null">Batal</button><button class="btn primary" @click="save">Simpan</button></template>
  </Modal>
</template>
