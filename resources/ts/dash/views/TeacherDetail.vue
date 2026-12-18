<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, post, put } from '@/api';
import { can, label } from '../session';
import { tgl, tone, since } from '../fmt';
import { act } from '../list';
import Modal from '../components/Modal.vue';
const id = Number(useRoute().params.id);
const d = ref<any>(null);
async function load() { d.value = await get('teachers/' + id); }
onMounted(load);
const pl = ref<any>(null); const schools = ref<any[]>([]);
async function openPlace() { pl.value = { school_id: null, valid_from: new Date().toISOString().slice(0, 10), reason: '', q: '' }; }
async function findSchool() { schools.value = (await get('schools?q=' + encodeURIComponent(pl.value.q))).data; }
async function place() { if (await act(() => post(`teachers/${id}/placement`, pl.value), 'Penempatan baru tersimpan; riwayat lama tetap.')) { pl.value = null; load(); } }
const ed = ref<any>(null);
async function saveEd() { if (await act(() => put('teachers/' + id, ed.value), 'Data guru diperbarui.')) { ed.value = null; load(); } }
</script>
<template>
  <div v-if="d">
    <RouterLink to="/guru" class="back">‹ Guru</RouterLink>
    <div class="head"><div><h1>{{ d.user.name }}</h1><p class="muted">{{ d.user.email }} · UUID <span class="mono small">{{ d.user.uuid }}</span></p></div>
      <div class="row" v-if="can('participant.edit')"><button class="btn sm" @click="ed = { name: d.user.name, phone: d.user.phone, position: d.profile?.position, grade: d.profile?.grade, subject: d.profile?.subject, status: d.user.status, reason: '' }">Ubah</button><button class="btn sm" @click="openPlace">Mutasi / penempatan</button></div></div>
    <div class="grid2">
      <div class="card"><dl class="kv"><dt>Jabatan</dt><dd>{{ d.profile?.position || '-' }}</dd><dt>Mapel</dt><dd>{{ d.profile?.subject || '-' }}</dd><dt>NIP</dt><dd>{{ d.profile?.has_nip ? 'tercatat (disembunyikan)' : '-' }}</dd>
        <dt>Login terakhir</dt><dd>{{ since(d.user.last_login_at) }}</dd><dt>Aktivitas</dt><dd><span v-if="d.activity" class="pill" :class="tone(d.activity.class)">{{ label('activity', d.activity.class) }}</span> {{ d.activity?.days }} hari aktif</dd>
        <dt>Akses Pluto</dt><dd><span class="pill" :class="d.entitlements.active ? 'ok' : 'err'">{{ d.entitlements.active ? 'aktif s.d. ' + tgl(d.entitlements.expires_on) : 'tidak aktif' }}</span></dd></dl></div>
      <div class="card"><h3>Riwayat sekolah</h3><ul class="plain small"><li v-for="h in d.histories" :key="h.id">{{ h.school?.name }} · {{ tgl(h.valid_from) }} – {{ h.valid_to ? tgl(h.valid_to) : 'sekarang' }} <span class="muted">({{ h.reason }})</span></li></ul>
        <div v-if="d.conflicts.length" class="notice warn small">Ada {{ d.conflicts.length }} catatan konflik identitas. <RouterLink to="/verifikasi">Tinjau</RouterLink></div></div>
    </div>
    <h2>Workshop</h2>
    <table class="tbl"><tbody><tr v-for="p in d.participations" :key="p.id"><td class="mono"><RouterLink :to="'/workshop/' + p.workshop.id">{{ p.workshop.code }}</RouterLink></td><td>{{ p.workshop.name }}</td><td class="small">{{ p.school?.name }}</td><td><span class="pill" :class="tone(p.status)">{{ label('participant', p.status) }}</span></td><td class="mono small">{{ p.certificate?.serial || '' }}</td></tr>
      <tr v-if="!d.participations.length"><td class="muted">Belum pernah ikut.</td></tr></tbody></table>
    <h2>Seat layanan</h2>
    <table class="tbl"><tbody><tr v-for="s in d.seats" :key="s.id"><td><RouterLink :to="'/kontrak/' + s.membership_id">{{ s.membership.number }}</RouterLink></td><td>{{ s.membership.plan.name }}</td><td class="small">{{ tgl(s.valid_from) }} – {{ tgl(s.valid_to) }}</td><td class="small">{{ s.end_reason || '' }}</td></tr>
      <tr v-if="!d.seats.length"><td class="muted">Tidak ada seat.</td></tr></tbody></table>
    <h2>Materi ({{ d.contents.length }})</h2>
    <table class="tbl"><tbody><tr v-for="c in d.contents.slice(0, 20)" :key="c.id" :class="{ dim: c.excluded }"><td>{{ c.title }}</td><td class="small">{{ c.subject }}</td><td><span class="pill" :class="tone(c.status)">{{ c.status }}</span></td><td class="small">v{{ c.version_count }}</td><td class="small">{{ tgl(c.source_created_at) }}</td></tr></tbody></table>
    <Modal v-if="pl" title="Mutasi / penempatan sekolah" @close="pl = null">
      <div class="row"><input v-model="pl.q" placeholder="Cari sekolah (nama/NPSN)" @keyup.enter="findSchool" /><button class="btn" @click="findSchool">Cari</button></div>
      <select v-if="schools.length" v-model="pl.school_id" class="gap-top"><option v-for="s in schools" :key="s.id" :value="s.id">{{ s.npsn }} · {{ s.name }}</option></select>
      <div class="fgrid gap-top"><label class="field"><span>Berlaku mulai</span><input type="date" v-model="pl.valid_from" /></label><label class="field"><span>Alasan / dasar SK</span><input v-model="pl.reason" /></label></div>
      <p class="hint">Laporan sebelum tanggal berlaku tetap memakai sekolah lama.</p>
      <template #foot><button class="btn primary" :disabled="!pl.school_id || pl.reason.length < 5" @click="place">Simpan</button></template>
    </Modal>
    <Modal v-if="ed" title="Ubah data guru" @close="ed = null">
      <div class="fgrid"><label class="field"><span>Nama</span><input v-model="ed.name" /></label><label class="field"><span>Telepon</span><input v-model="ed.phone" /></label>
        <label class="field"><span>Jabatan</span><input v-model="ed.position" /></label><label class="field"><span>Mapel</span><input v-model="ed.subject" /></label>
        <label class="field"><span>Status akun</span><select v-model="ed.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label>
        <label class="field"><span>Alasan perubahan</span><input v-model="ed.reason" /></label></div>
      <template #foot><button class="btn primary" :disabled="ed.reason.length < 5" @click="saveEd">Simpan</button></template>
    </Modal>
  </div>
</template>
