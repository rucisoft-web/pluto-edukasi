<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, post } from '@/api';
import { session, label } from '../dash/session';
import { tgl, since, num, isoDate } from '../dash/fmt';
import { act } from '../dash/list';
import MapView from '../dash/components/MapView.vue';
import Modal from '../dash/components/Modal.vue';
import Fields from '../dash/components/Fields.vue';
const id = +useRoute().params.id;
const d = ref<any>(null); const fu = ref<any>(null); const people = ref<any[]>([]);
async function load() { d.value = await get('gov/schools/' + id); }
async function openFu() { people.value = (await get('gov/assignees?school_id=' + id)).data; const due = new Date(); due.setDate(due.getDate() + 14); fu.value = reactive({ school_id: id, title: 'Pendampingan guru belum aktif di ' + d.value.school.name, assigned_to: null, due_at: isoDate(due), priority: 'sedang' }); }
async function saveFu() { if (await act(() => post('gov/follow-ups', fu.value), 'Tindak lanjut dibuat dan ditugaskan.')) { fu.value = null; load(); } }
onMounted(load);
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <template v-else>
    <div class="head"><div><RouterLink to="/sekolah" class="small">‹ Sekolah</RouterLink><h1>{{ d.school.name }}</h1><p class="muted">NPSN {{ d.school.npsn }} · {{ (d.school.level || '').toUpperCase() }} {{ d.school.ownership }} · Kec. {{ d.school.kecamatan }}</p></div><button v-if="session.me!.scope.followup" class="btn primary" @click="openFu">+ Tindak lanjut</button></div>
    <div class="stat-row"><div class="stat"><b>{{ d.stats.participants }}</b><span>Guru peserta</span></div><div class="stat"><b>{{ d.stats.active_30 }}</b><span>Aktif 30 hari</span></div><div class="stat"><b>{{ num(d.stats.contents) }}</b><span>Materi</span></div><div class="stat"><b>{{ d.stats.ifp }}</b><span>IFP · {{ d.stats.ifp_sessions_30 }} sesi/30 hr</span></div><div class="stat"><b class="sm">{{ d.stats.last_sync ? since(d.stats.last_sync) : '-' }}</b><span>Sinkron terakhir</span></div></div>
    <div class="split">
      <div class="card"><h3>Profil</h3><dl class="dl"><dt>Alamat</dt><dd>{{ d.school.address }}</dd><dt>Kepala sekolah</dt><dd>{{ d.school.principal_name }}</dd><dt>Guru / siswa</dt><dd>{{ d.school.teacher_count }} / {{ d.school.student_count }} <span class="small muted">(per {{ tgl(d.school.counts_as_of) }})</span></dd></dl>
        <MapView v-if="d.school.mapped" :points="[{ ...d.school, color: 'biru' }]" :maps-key="session.me!.config.maps_key" :center="[d.school.lat, d.school.lng]" :zoom="15" height="240px" class="gap-top" /><p v-else class="small muted">Lokasi sekolah belum terverifikasi.</p></div>
      <div v-if="d.detail" class="card"><h3>Tindak lanjut</h3><table class="tbl"><tr v-for="t in d.tasks || []" :key="t.id"><td>{{ t.title }}<div class="small muted">{{ t.assignee?.name }} · tenggat {{ tgl(t.due_at) }}</div></td><td>{{ label('task', t.status) }}</td></tr><tr v-if="!(d.tasks || []).length"><td class="muted">Belum ada.</td></tr></table></div>
    </div>
    <div class="card gap-top"><h3>Guru peserta</h3>
      <table v-if="d.detail" class="tbl"><thead><tr><th>Nama</th><th>Workshop</th><th>Status</th><th>Aktivitas</th><th>Aktif terakhir</th></tr></thead><tbody><tr v-for="t in d.teachers" :key="t.id"><td>{{ t.name }}</td><td>{{ t.workshop }}</td><td>{{ t.status }}</td><td>{{ t.activity }}</td><td class="small">{{ t.last_active ? tgl(t.last_active) : '-' }}</td></tr></tbody></table>
      <p v-else class="muted small">Scope Anda hanya mencakup data agregat. Daftar nama guru tidak ditampilkan.</p></div>
  </template>
  <Modal v-if="fu" title="Buat tindak lanjut" @close="fu = null">
    <Fields :model="fu" :fields="[{ k: 'title', l: 'Judul', req: true }, { k: 'assigned_to', l: 'Ditugaskan ke', t: 'select', o: people.map((p) => ({ v: p.id, l: p.name + ' · ' + p.label })), req: true }, { k: 'due_at', l: 'Tenggat', t: 'date', half: true }, { k: 'priority', l: 'Prioritas', t: 'select', o: ['tinggi', 'sedang', 'rendah'].map((v) => ({ v, l: v })), half: true }]" />
    <template #foot><button class="btn" @click="fu = null">Batal</button><button class="btn primary" :disabled="!fu.assigned_to" @click="saveFu">Simpan</button></template>
  </Modal>
</template>
