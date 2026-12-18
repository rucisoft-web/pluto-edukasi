<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get, put } from '@/api';
import { can } from '../../session';
import { act } from '../../list';
import Fields from '../../components/Fields.vue';
const o = ref<any>(null); const site = ref<any>(null);
const cnt = (kind: string, status: string) => (o.value?.posts || []).find((r: any) => r.kind === kind && r.status === status)?.n || 0;
async function load() { [o.value, site.value] = await Promise.all([get('cms/overview'), get('cms/site')]); site.value = reactive(site.value); }
async function save() { if (await act(() => put('cms/site', site.value), 'Teks situs disimpan.')) load(); }
onMounted(load);
</script>
<template>
  <div class="head"><div><h1>Situs & CMS</h1><p class="muted">Isi situs publik Pluto Edukasi: halaman produk, berita, halaman informasi, gambar, dan pesan dari pengunjung.</p></div><a href="/" target="_blank" class="btn">Lihat situs ↗</a></div>
  <div v-if="!o" class="muted">Memuat…</div>
  <template v-else>
    <div class="kpis">
      <RouterLink to="/cms/produk" class="kpi click"><span class="kpi-n">Halaman produk</span><b>{{ o.products.terbit }}</b><span class="kpi-f">terbit · {{ o.products.draf }} draf</span></RouterLink>
      <RouterLink to="/cms/berita" class="kpi click"><span class="kpi-n">Berita</span><b>{{ cnt('berita', 'terbit') }}</b><span class="kpi-f">terbit · {{ cnt('berita', 'draf') }} draf</span></RouterLink>
      <RouterLink to="/cms/laporan" class="kpi click" :class="{ miss: o.reports?.menunggu }"><span class="kpi-n">Laporan workshop</span><b>{{ o.reports?.terbit ?? 0 }}</b><span class="kpi-f">terbit · {{ o.reports?.draf ?? 0 }} draf · {{ o.reports?.menunggu ?? 0 }} workshop belum dilaporkan</span></RouterLink>
      <RouterLink to="/cms/halaman" class="kpi click"><span class="kpi-n">Halaman informasi</span><b>{{ cnt('halaman', 'terbit') }}</b><span class="kpi-f">terbit · {{ cnt('halaman', 'draf') }} draf</span></RouterLink>
      <RouterLink v-if="can('cms.inquiry')" to="/cms/pesan" class="kpi click" :class="{ miss: o.inquiries.baru }"><span class="kpi-n">Pesan masuk baru</span><b>{{ o.inquiries.baru }}</b><span class="kpi-f">{{ o.inquiries.total_30 }} pesan dalam 30 hari</span></RouterLink>
      <RouterLink to="/cms/media" class="kpi click"><span class="kpi-n">Pustaka gambar</span><b>{{ o.media }}</b><span class="kpi-f">gambar</span></RouterLink>
    </div>
    <div class="card" v-if="site">
      <h3>Teks beranda dan kontak</h3>
      <p class="small muted">Tampil di beranda, kaki situs, dan halaman Kontak.</p>
      <Fields :model="site" :fields="[
        { k: 'hero_eyebrow', l: 'Label kecil di atas judul' },
        { k: 'hero_title', l: 'Judul utama beranda', req: true },
        { k: 'hero_text', l: 'Paragraf pembuka', t: 'textarea' },
        { k: 'gov_title', l: 'Judul bagian pemerintah daerah', half: true },
        { k: 'company', l: 'Nama perusahaan', half: true },
        { k: 'gov_text', l: 'Teks bagian pemerintah daerah', t: 'textarea' },
        { k: 'contact_email', l: 'Email kontak', t: 'email', half: true },
        { k: 'contact_phone', l: 'Telepon', half: true },
        { k: 'whatsapp', l: 'Nomor WhatsApp', half: true, ph: '6281234567890', hint: 'Awali dengan 62, tanpa spasi. Kosongkan bila tidak dipakai.' },
        { k: 'address', l: 'Alamat', half: true },
      ]" />
      <div v-if="can('cms.edit')" class="row end"><button class="btn primary" @click="save">Simpan</button></div>
    </div>
  </template>
</template>
