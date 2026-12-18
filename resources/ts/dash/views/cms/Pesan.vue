<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { put } from '@/api';
import { tgl, since, tone } from '../../fmt';
import { act, useList } from '../../list';
import Modal from '../../components/Modal.vue';
import Pager from '../../components/Pager.vue';
const ROLE: Record<string, string> = { guru: 'Guru', kepala_sekolah: 'Kepala sekolah / yayasan', dinas: 'Dinas / pemda', orang_tua: 'Orang tua / siswa', mitra: 'Calon mitra', lainnya: 'Lainnya' };
const ST = [{ v: 'baru', l: 'Baru' }, { v: 'diproses', l: 'Diproses' }, { v: 'selesai', l: 'Selesai' }, { v: 'spam', l: 'Spam' }];
const L = useList('cms/inquiries', { status: 'baru', q: '' });
const sel = ref<any>(null);
function open(i: any) { sel.value = reactive({ ...i, next: i.status === 'baru' ? 'diproses' : i.status }); }
async function save() { if (await act(() => put('cms/inquiries/' + sel.value.id, { status: sel.value.next, note: sel.value.note }), 'Pesan diperbarui.')) { sel.value = null; L.load(); } }
const mail = (i: any) => `mailto:${i.email}?subject=${encodeURIComponent('Re: pertanyaan Anda di situs Pluto Edukasi')}`;
onMounted(() => L.load());
</script>
<template>
  <div class="head"><div><RouterLink to="/cms" class="small">‹ Situs & CMS</RouterLink><h1>Pesan masuk</h1><p class="muted">Pesan dari formulir Kontak di situs. Balas lewat email, lalu tandai selesai.</p></div></div>
  <div class="tabs"><button v-for="s in [{ v: '', l: 'Semua' }, ...ST]" :key="s.v" :class="{ on: L.f.status === s.v }" @click="L.f.status = s.v; L.load(1)">{{ s.l }} <small v-if="s.v && L.extra.value.counts?.[s.v]">{{ L.extra.value.counts[s.v] }}</small></button></div>
  <div class="toolbar"><input v-model="L.f.q" placeholder="Cari nama, email, instansi…" @input="L.search" /></div>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Pengirim</th><th>Pesan</th><th>Produk</th><th>Masuk</th><th>Status</th></tr></thead><tbody>
    <tr v-for="i in L.rows.value || []" :key="i.id" class="click" @click="open(i)">
      <td><b>{{ i.name }}</b><div class="small muted">{{ i.institution || i.email }}{{ i.role ? ' · ' + ROLE[i.role] : '' }}</div></td>
      <td class="small" style="max-width:420px">{{ i.message.length > 140 ? i.message.slice(0, 140) + '…' : i.message }}</td>
      <td class="small">{{ i.product || 'Umum' }}</td>
      <td class="small nowrap">{{ since(i.created_at) }}</td>
      <td><span class="pill" :class="tone(i.status === 'selesai' ? 'selesai' : i.status === 'spam' ? 'ditolak' : i.status === 'baru' ? 'baru' : 'proses')">{{ i.status }}</span></td>
    </tr>
    <tr v-if="L.rows.value && !L.rows.value.length"><td colspan="5" class="muted">Tidak ada pesan.</td></tr>
  </tbody></table></div>
  <Pager :meta="L.meta.value" @go="L.load" />
  <Modal v-if="sel" :title="'Pesan dari ' + sel.name" @close="sel = null">
    <dl class="dl"><dt>Email</dt><dd><a :href="mail(sel)">{{ sel.email }}</a></dd><dt v-if="sel.phone">Telepon</dt><dd v-if="sel.phone">{{ sel.phone }}</dd><dt v-if="sel.institution">Instansi</dt><dd v-if="sel.institution">{{ sel.institution }}</dd>
      <dt>Peran</dt><dd>{{ ROLE[sel.role] || '-' }}</dd><dt>Produk</dt><dd>{{ sel.product || 'Umum' }}</dd><dt>Masuk</dt><dd>{{ tgl(sel.created_at, true) }}</dd>
      <dt v-if="sel.handler">Ditangani</dt><dd v-if="sel.handler">{{ sel.handler }} · {{ tgl(sel.handled_at, true) }}</dd></dl>
    <div class="msg pre">{{ sel.message }}</div>
    <label class="field"><span>Status</span><select v-model="sel.next"><option v-for="s in ST" :key="s.v" :value="s.v">{{ s.l }}</option></select></label>
    <label class="field"><span>Catatan internal</span><textarea v-model="sel.note" rows="3" placeholder="Mis. sudah dibalas, dijadwalkan demo 20 Des"></textarea></label>
    <template #foot><a :href="mail(sel)" class="btn">✉ Balas lewat email</a><span class="grow"></span><button class="btn" @click="sel = null">Tutup</button><button class="btn primary" @click="save">Simpan</button></template>
  </Modal>
</template>
