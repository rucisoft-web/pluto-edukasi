<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, upload } from '@/api';
import { can } from '../session';
import { tgl, tone, since } from '../fmt';
import { act, useList } from '../list';
import Pager from '../components/Pager.vue';
import Modal from '../components/Modal.vue';
import Fields from '../components/Fields.vue';
const staff = can('support.view');
const L = useList('tickets', { status: staff ? 'open,in_progress,waiting' : '' });
const CAT = [{ v: 'akses', l: 'Akses akun / seat' }, { v: 'materi', l: 'Materi & Studio' }, { v: 'perangkat', l: 'Perangkat / Player / IFP' }, { v: 'billing', l: 'Tagihan & pembayaran' }, { v: 'koreksi_data', l: 'Koreksi data' }, { v: 'workshop', l: 'Workshop & sertifikat' }, { v: 'lainnya', l: 'Lainnya' }];
const ST: Record<string, string> = { open: 'Baru', in_progress: 'Diproses', waiting: 'Menunggu pelapor', resolved: 'Selesai', closed: 'Ditutup' };
const nw = ref<any>(null); const t = ref<any>(null); const people = ref<any[]>([]);
const rp_ = reactive<any>({ body: '', internal: false, status: null, assigned_to: null, attachment: null });
function fd(o: Record<string, any>) { const f = new FormData(); for (const [k, v] of Object.entries(o)) if (v !== null && v !== undefined && v !== '') f.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v); return f; }
async function save() { if (await act(() => upload('tickets', fd(nw.value)), 'Tiket dikirim. Tim dukungan akan merespons sesuai SLA.')) { nw.value = null; L.load(1); } }
async function open(x: any) { t.value = await get('tickets/' + x.id); Object.assign(rp_, { body: '', internal: false, status: null, assigned_to: t.value.assigned_to, attachment: null }); if (staff && !people.value.length) people.value = (await get('assignees')).data; }
async function reply() { if (await act(() => upload(`tickets/${t.value.id}/reply`, fd(rp_)), 'Balasan terkirim.')) { await open(t.value); L.load(); } }
onMounted(() => L.load(1));
</script>
<template>
  <div class="head"><div><h1>{{ staff ? 'Tiket dukungan' : 'Bantuan' }}</h1><p class="muted">{{ staff ? 'Antrean tiket dengan SLA per prioritas (tinggi 4 jam, sedang 24 jam, rendah 72 jam).' : 'Laporkan kendala akses, materi, perangkat, tagihan, atau sertifikat.' }}</p></div><button class="btn primary" @click="nw = reactive({ category: 'akses', subject: '', body: '', priority: 'sedang', attachment: null })">+ Tiket baru</button></div>
  <div v-if="staff" class="toolbar"><select v-model="L.f.status" @change="L.load(1)"><option value="open,in_progress,waiting">Belum selesai</option><option value="resolved,closed">Selesai</option><option value="">Semua</option></select></div>
  <table class="tbl"><thead><tr><th>Nomor</th><th>Subjek</th><th v-if="staff">Pelapor</th><th>Kategori</th><th>Prioritas</th><th>SLA</th><th>Status</th><th v-if="staff">Petugas</th></tr></thead><tbody>
    <tr v-if="L.rows.value && !L.rows.value.length"><td colspan="8" class="muted">Belum ada tiket.</td></tr>
    <tr v-for="x in L.rows.value || []" :key="x.id" class="click" @click="open(x)"><td class="mono small">{{ x.number }}</td><td>{{ x.subject }}</td><td v-if="staff" class="small">{{ x.user?.name }}</td><td class="small">{{ CAT.find((c) => c.v === x.category)?.l || x.category }}</td><td><span class="pill" :class="x.priority === 'tinggi' ? 'bad' : x.priority === 'sedang' ? 'warn' : 'muted'">{{ x.priority }}</span></td><td class="small" :class="x.sla_breached ? 'bad-text' : ''">{{ tgl(x.sla_due_at, true) }}<span v-if="x.sla_breached"> · lewat SLA</span></td><td><span class="pill" :class="tone(x.status)">{{ ST[x.status] || x.status }}</span></td><td v-if="staff" class="small">{{ x.assignee?.name }}</td></tr>
  </tbody></table>
  <Pager :meta="L.meta.value" @go="L.load" />
  <Modal v-if="nw" title="Tiket baru" @close="nw = null">
    <Fields :model="nw" :fields="[{ k: 'category', l: 'Kategori', t: 'select', o: CAT, half: true }, { k: 'priority', l: 'Prioritas', t: 'select', o: ['tinggi', 'sedang', 'rendah'].map((v) => ({ v, l: v })), half: true }, { k: 'subject', l: 'Subjek', req: true }, { k: 'body', l: 'Uraian', t: 'textarea', req: true }, { k: 'attachment', l: 'Lampiran (opsional, PDF/JPG/PNG)', t: 'file' }]" />
    <template #foot><button class="btn" @click="nw = null">Batal</button><button class="btn primary" :disabled="!nw.subject || !nw.body" @click="save">Kirim</button></template>
  </Modal>
  <Modal v-if="t" :title="t.number + ' · ' + t.subject" wide @close="t = null">
    <div class="small muted">{{ t.user?.name }} · {{ CAT.find((c) => c.v === t.category)?.l }} · prioritas {{ t.priority }} · SLA {{ tgl(t.sla_due_at, true) }} · <b>{{ ST[t.status] }}</b></div>
    <div class="thread gap-top"><div v-for="m in t.messages" :key="m.id" class="msg" :class="{ internal: m.internal, mine: m.author_id !== t.user_id }"><div class="small"><b>{{ m.author?.name }}</b> · {{ since(m.created_at) }}<span v-if="m.internal" class="pill warn">catatan internal</span></div><div style="white-space:pre-line">{{ m.body }}</div><a v-if="m.attachment_path" :href="`/api/tickets/${t.id}/messages/${m.id}/attachment`" target="_blank" class="small">📎 {{ m.attachment_name }}</a></div></div>
    <template v-if="t.status !== 'closed'">
      <label class="field gap-top"><span>Balasan</span><textarea v-model="rp_.body" rows="3" /></label>
      <div v-if="can('support.edit')" class="row"><label class="row small"><input type="checkbox" v-model="rp_.internal" /> Catatan internal (tidak terlihat pelapor)</label><select v-model="rp_.status"><option :value="null">Status tetap</option><option v-for="(l, k) in ST" :key="k" :value="k">{{ l }}</option></select><select v-model="rp_.assigned_to"><option :value="null">— petugas —</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select></div>
      <input type="file" class="gap-top" @change="rp_.attachment = ($event.target as HTMLInputElement).files?.[0] || null" />
    </template>
    <template #foot><button class="btn" @click="t = null">Tutup</button><button v-if="t.status !== 'closed'" class="btn primary" :disabled="!rp_.body" @click="reply">Kirim balasan</button></template>
  </Modal>
</template>
