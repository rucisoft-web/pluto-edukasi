<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, post } from '@/api';
import { tgl, since, tone, isoDate } from '../../fmt';
import { act } from '../../list';
import { promptBox } from '../../ui';
import Modal from '../../components/Modal.vue';
const rows = ref<any[] | null>(null); const roles = ref<Record<string, string>>({});
const PERM: Record<string, string> = { aggregate: 'Agregat', detail: 'Detail guru', followup: 'Tindak lanjut', export: 'Ekspor' };
async function load() { const r: any = await get('admin/officials'); rows.value = r.data; roles.value = r.roles; }
const scopeText = (s: any) => [s.region?.name, s.school?.name, s.education_level?.toUpperCase(), s.program?.code].filter(Boolean).join(' · ');
const ed = ref<any>(null); const orgs = ref<any[]>([]); const regions = ref<any[]>([]); const programs = ref<any[]>([]); const schools = ref<any[]>([]);
async function open(u: any) {
  if (!orgs.value.length) {
    orgs.value = (await get('admin/gov-organizations')).data; programs.value = (await get('programs')).data;
    const prov = (await get('regions')).data; const out: any[] = [];
    for (const p of prov) { out.push({ ...p, depth: 0 }); if (p.children_count) for (const k of (await get('regions?parent_id=' + p.id)).data) { out.push({ ...k, depth: 1 }); if (k.name === 'Kabupaten Bandung') for (const c of (await get('regions?parent_id=' + k.id)).data) out.push({ ...c, depth: 2 }); } }
    regions.value = out;
  }
  ed.value = reactive({ u, organization_id: null, role_code: 'pengawas', position_title: '', valid_from: isoDate(new Date()), valid_to: '', approval_ref: '', scopes: [{ region_id: null, school_id: null, education_level: null, program_id: null, permission: 'aggregate' }] });
}
async function findSchool(q: string) { schools.value = q.length > 2 ? (await get('schools?q=' + encodeURIComponent(q))).data : []; }
async function save() { const e = ed.value; const { u, ...body } = e; if (await act(() => post(`admin/officials/${u.id}/assignments`, body), 'Penugasan disimpan. Scope berlaku pada login/permintaan berikutnya.')) { ed.value = null; load(); } }
async function revoke(a: any) { const reason = await promptBox('Cabut penugasan', `${a.position_title}. Sesi dan token pejabat dicabut segera; data tidak lagi dapat diakses.`, 'mis. mutasi jabatan per SK …', 'Cabut'); if (reason && (await act(() => post(`admin/assignments/${a.id}/revoke`, { reason }), 'Penugasan dicabut.'))) load(); }
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Pejabat & scope akses</h1><p class="muted">Akses pejabat ditentukan oleh penugasan jabatan berdokumen (SK/surat tugas) dengan masa berlaku, wilayah/sekolah, jenjang, program, dan izin. Kepala daerah hanya melihat agregat.</p></div><RouterLink to="/admin/pengguna" class="btn">+ Akun pejabat</RouterLink></div>
  <div v-for="u in rows || []" :key="u.id" class="card gap-bottom">
    <div class="row between"><div><b>{{ u.name }}</b> <span class="small muted">{{ u.email }}</span><div class="small muted">MFA {{ u.mfa_enabled_at ? 'aktif' : 'belum' }} · login {{ u.last_login_at ? since(u.last_login_at) : 'belum pernah' }}</div></div><button class="btn sm" @click="open(u)">+ Penugasan</button></div>
    <table class="tbl gap-top"><tr v-for="a in u.assignments" :key="a.id" :class="{ dim: a.status !== 'aktif' }"><td><b>{{ a.position_title }}</b><div class="small muted">{{ roles[a.role_code] }} · {{ a.organization?.name }}</div></td><td class="small">{{ tgl(a.valid_from) }} – {{ a.valid_to ? tgl(a.valid_to) : 'tanpa batas' }}<div class="muted">{{ a.approval_ref }}</div></td>
      <td class="small"><div v-for="s in a.scopes" :key="s.id"><span class="pill">{{ PERM[s.permission] }}</span> {{ scopeText(s) }}</div></td><td><span class="pill" :class="tone(a.status)">{{ a.status }}</span><div v-if="a.revoked_reason" class="small">{{ a.revoked_reason }}</div></td>
      <td class="right"><button v-if="a.status === 'aktif'" class="btn sm ghost" @click="revoke(a)">Cabut</button></td></tr>
      <tr v-if="!u.assignments.length"><td class="muted">Belum ada penugasan; akun belum dapat melihat data.</td></tr></table>
  </div>
  <Modal v-if="ed" :title="'Penugasan: ' + ed.u.name" wide @close="ed = null">
    <div class="fgrid">
      <label class="field half"><span>Instansi *</span><select v-model="ed.organization_id"><option v-for="o in orgs" :key="o.id" :value="o.id">{{ o.name }}</option></select></label>
      <label class="field half"><span>Peran *</span><select v-model="ed.role_code"><option v-for="(l, k) in roles" :key="k" :value="k">{{ l }}</option></select></label>
      <label class="field"><span>Jabatan *</span><input v-model="ed.position_title" placeholder="mis. Pengawas SD Wilayah Soreang" /></label>
      <label class="field half"><span>Berlaku mulai</span><input v-model="ed.valid_from" type="date" /></label><label class="field half"><span>Sampai (opsional)</span><input v-model="ed.valid_to" type="date" /></label>
      <label class="field"><span>Dasar penugasan (SK/surat tugas) *</span><input v-model="ed.approval_ref" /></label>
    </div>
    <h4 class="gap-top">Scope</h4>
    <div v-for="(s, i) in ed.scopes" :key="i" class="row wrap gap-bottom">
      <select v-model="s.region_id"><option :value="null">— wilayah —</option><option v-for="r in regions" :key="r.id" :value="r.id">{{ '  '.repeat(r.depth) + r.name }}</option></select>
      <input placeholder="atau cari sekolah…" @input="findSchool(($event.target as HTMLInputElement).value)" style="width:160px" />
      <select v-model="s.school_id"><option :value="null">— sekolah —</option><option v-for="x in schools" :key="x.id" :value="x.id">{{ x.name }}</option></select>
      <select v-model="s.education_level"><option :value="null">Semua jenjang</option><option v-for="l in ['sd', 'smp', 'sma', 'smk', 'slb']" :key="l" :value="l">{{ l.toUpperCase() }}</option></select>
      <select v-model="s.program_id"><option :value="null">Semua program</option><option v-for="p in programs" :key="p.id" :value="p.id">{{ p.code }}</option></select>
      <select v-model="s.permission"><option v-for="(l, k) in PERM" :key="k" :value="k">{{ l }}</option></select>
      <button class="btn sm ghost" @click="ed.scopes.splice(i, 1)">✕</button>
    </div>
    <button class="btn sm" @click="ed.scopes.push({ region_id: null, school_id: null, education_level: null, program_id: null, permission: 'aggregate' })">+ Scope</button>
    <p class="small muted">Izin detail guru tidak dapat diberikan kepada gubernur/bupati. Detail otomatis mencakup agregat.</p>
    <template #foot><button class="btn" @click="ed = null">Batal</button><button class="btn primary" :disabled="!ed.organization_id || !ed.position_title || !ed.approval_ref" @click="save">Simpan penugasan</button></template>
  </Modal>
</template>
