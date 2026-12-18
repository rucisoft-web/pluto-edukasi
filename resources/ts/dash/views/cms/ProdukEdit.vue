<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post, put, del } from '@/api';
import { can } from '../../session';
import { tgl } from '../../fmt';
import { act } from '../../list';
import { confirmBox } from '../../ui';
import Fields from '../../components/Fields.vue';
import MdEditor from '../../components/MdEditor.vue';
import MediaPicker from '../../components/MediaPicker.vue';
import Revisions from '../../components/Revisions.vue';
const route = useRoute(); const router = useRouter();
const isNew = route.params.id === 'baru';
const p = ref<any>(null); const revs = ref<any[]>([]); const hero = ref<any>(null); const gallery = ref<any[]>([]);
const pick = ref<'' | 'hero' | 'gallery'>('');
const aud = ref('');
const ed = computed(() => can('cms.edit'));
const slugTouched = ref(!isNew);
function slugify(s: string) { return s.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80); }
async function load() {
  if (isNew) {
    p.value = reactive({ name: '', slug: '', kind: 'aplikasi', tagline: '', summary: '', body: '', icon: '✨', color: '#1769C2', app_url: '', cta_label: '', audiences: [], features: [], faqs: [], hero_media_id: null, gallery: [], seo_title: '', seo_description: '', sort: 100, status: 'draf' });
    return;
  }
  const d = await get('cms/products/' + route.params.id);
  hero.value = d.hero; gallery.value = d.gallery_media || []; revs.value = d.revisions || [];
  p.value = reactive({ ...d, audiences: d.audiences || [], features: d.features || [], faqs: d.faqs || [], gallery: d.gallery || [] });
}
watch(() => p.value?.name, (n) => { if (isNew && !slugTouched.value && n !== undefined) p.value.slug = slugify(n); });
watch(() => p.value?.slug, (s) => { if (isNew && p.value && s !== slugify(p.value.name || '')) slugTouched.value = true; });
function addAud() { const v = aud.value.trim(); if (v && !p.value.audiences.includes(v)) p.value.audiences.push(v); aud.value = ''; }
function mv(arr: any[], i: any, d: number) { i = +i; const j = i + d; if (j >= 0 && j < arr.length) [arr[i], arr[j]] = [arr[j], arr[i]]; }
function onPick(m: any) {
  if (pick.value === 'hero') { hero.value = m; p.value.hero_media_id = m.id; }
  else if (!p.value.gallery.includes(m.id)) { p.value.gallery.push(m.id); gallery.value.push(m); }
  pick.value = '';
}
function rmGal(i: any) { p.value.gallery.splice(i, 1); gallery.value.splice(i, 1); }
async function save(status?: string) {
  const body = { ...p.value, ...(status ? { status } : {}) };
  const r: any = await act(() => (isNew ? post('cms/products', body) : put('cms/products/' + p.value.id, body)), status === 'terbit' ? 'Produk diterbitkan.' : status === 'draf' ? 'Produk ditarik dari situs.' : 'Perubahan disimpan.');
  if (r) { if (isNew) router.replace('/cms/produk/' + r.id).then(() => location.reload()); else load(); }
}
async function remove() { if (await confirmBox('Hapus produk', `Halaman ${p.value.name} dan riwayatnya dihapus permanen. Berita yang terkait tetap ada.`, 'Hapus', true)) { if (await act(() => del('cms/products/' + p.value.id), 'Produk dihapus.')) router.push('/cms/produk'); } }
onMounted(load);
</script>
<template>
  <div v-if="!p" class="muted">Memuat…</div>
  <template v-else>
    <div class="head"><div><RouterLink to="/cms/produk" class="small">‹ Halaman produk</RouterLink><h1>{{ isNew ? 'Produk baru' : p.name }}</h1><p v-if="!isNew" class="muted">/produk/{{ p.slug }} · diubah {{ tgl(p.updated_at, true) }}</p></div>
      <div class="row">
        <a v-if="!isNew" :href="'/produk/' + p.slug" target="_blank" class="btn">{{ p.status === 'terbit' ? 'Lihat di situs ↗' : 'Pratinjau ↗' }}</a>
        <template v-if="ed">
          <button class="btn" @click="save()">Simpan</button>
          <button v-if="p.status !== 'terbit'" class="btn primary" @click="save('terbit')">Terbitkan</button>
          <button v-else class="btn ghost" @click="save('draf')">Tarik dari situs</button>
        </template>
      </div></div>
    <p v-if="p.status !== 'terbit'" class="notice warn small">Draf: belum terlihat oleh pengunjung. Tim CMS bisa melihat pratinjaunya.</p>
    <div class="split">
      <div class="stack-cards">
        <div class="card"><h3>Identitas</h3>
          <Fields :model="p" :fields="[
            { k: 'name', l: 'Nama produk', req: true, half: true },
            { k: 'slug', l: 'Alamat (slug)', req: true, half: true, hint: '/produk/' + (p.slug || '…') },
            { k: 'tagline', l: 'Tagline', hint: 'Satu kalimat janji utama produk.' },
            { k: 'summary', l: 'Ringkasan', t: 'textarea', hint: 'Tampil di kartu produk dan bagian atas halaman.' },
            { k: 'icon', l: 'Ikon (emoji)', half: true },
            { k: 'kind', l: 'Jenis', t: 'select', o: [{ v: 'aplikasi', l: 'Aplikasi' }, { v: 'format', l: 'Format konten' }], half: true },
            { k: 'app_url', l: 'Alamat aplikasi', half: true, ph: 'https://…' },
            { k: 'cta_label', l: 'Teks tombol', half: true, ph: 'Buka ' + (p.name || 'aplikasi') },
          ]" />
          <label class="field"><span>Warna</span><span class="row"><input type="color" v-model="p.color" style="width:60px;min-height:38px;padding:2px" /><input v-model="p.color" style="width:120px" /><span class="swatch" :style="{ background: p.color }">{{ p.icon }} {{ p.name || 'Contoh' }}</span></span></label>
          <label class="field"><span>Untuk siapa</span>
            <span class="chips"><span v-for="(a, i) in p.audiences" :key="a" class="pill">{{ a }} <button v-if="ed" class="x" @click="p.audiences.splice(i, 1)" aria-label="Hapus">×</button></span>
              <input v-if="ed" v-model="aud" placeholder="Tambah, lalu Enter" style="width:200px" @keydown.enter.prevent="addAud" /></span></label>
        </div>
        <div class="card"><div class="row between"><h3>Fitur ({{ p.features.length }})</h3><button v-if="ed" class="btn sm" @click="p.features.push({ icon: '✓', title: '', text: '' })">+ Fitur</button></div>
          <div v-for="(f, i) in p.features" :key="i" class="rep-row">
            <input v-model="f.icon" class="rep-ic" maxlength="16" />
            <div class="grow"><input v-model="f.title" placeholder="Judul fitur" /><textarea v-model="f.text" rows="2" placeholder="Penjelasan singkat"></textarea></div>
            <div v-if="ed" class="col-btns"><button class="btn sm ghost" @click="mv(p.features, i, -1)">▲</button><button class="btn sm ghost" @click="mv(p.features, i, 1)">▼</button><button class="btn sm ghost" @click="p.features.splice(i, 1)">✕</button></div>
          </div>
          <p v-if="!p.features.length" class="small muted">Belum ada fitur.</p>
        </div>
        <div class="card"><h3>Isi halaman</h3><p class="small muted">Bagian bebas di bawah daftar fitur: cara kerja, tabel, gambar tambahan.</p><MdEditor v-model="p.body" :rows="16" /></div>
        <div class="card"><div class="row between"><h3>Pertanyaan umum ({{ p.faqs.length }})</h3><button v-if="ed" class="btn sm" @click="p.faqs.push({ q: '', a: '' })">+ Pertanyaan</button></div>
          <div v-for="(f, i) in p.faqs" :key="i" class="rep-row">
            <div class="grow"><input v-model="f.q" placeholder="Pertanyaan" /><textarea v-model="f.a" rows="2" placeholder="Jawaban (boleh Markdown)"></textarea></div>
            <div v-if="ed" class="col-btns"><button class="btn sm ghost" @click="mv(p.faqs, i, -1)">▲</button><button class="btn sm ghost" @click="mv(p.faqs, i, 1)">▼</button><button class="btn sm ghost" @click="p.faqs.splice(i, 1)">✕</button></div>
          </div>
        </div>
      </div>
      <div class="stack-cards">
        <div class="card"><h3>Gambar utama</h3>
          <div class="hero-pick" @click="ed && (pick = 'hero')"><img v-if="hero" :src="hero.url" :alt="hero.alt" /><span v-else>{{ ed ? '+ Pilih gambar' : 'Tanpa gambar' }}</span></div>
          <div v-if="ed && hero" class="row gap-top"><button class="btn sm" @click="pick = 'hero'">Ganti</button><button class="btn sm ghost" @click="hero = null; p.hero_media_id = null">Lepas</button></div>
        </div>
        <div class="card"><div class="row between"><h3>Galeri ({{ gallery.length }})</h3><button v-if="ed" class="btn sm" @click="pick = 'gallery'">+ Gambar</button></div>
          <div class="gal-edit"><div v-for="(g, i) in gallery" :key="g.id"><img :src="g.url" :alt="g.alt" /><div class="row"><button v-if="ed" class="btn sm ghost" @click="mv(gallery, i, -1); mv(p.gallery, i, -1)">◀</button><button v-if="ed" class="btn sm ghost" @click="mv(gallery, i, 1); mv(p.gallery, i, 1)">▶</button><button v-if="ed" class="btn sm ghost" @click="rmGal(i)">✕</button></div></div></div>
        </div>
        <div class="card"><h3>Mesin pencari</h3>
          <Fields :model="p" :fields="[{ k: 'seo_title', l: 'Judul halaman', hint: 'Kosong = nama produk' }, { k: 'seo_description', l: 'Deskripsi', t: 'textarea', hint: 'Kosong = ringkasan. Maks. 200 karakter.' }]" />
          <p class="small muted">{{ (p.seo_description || p.summary || '').length }} karakter</p>
        </div>
        <Revisions v-if="!isNew" type="produk" :id="p.id" :rows="revs" :can-edit="ed" @restored="load" />
        <button v-if="ed && !isNew && p.status !== 'terbit'" class="btn ghost danger" @click="remove">Hapus produk</button>
      </div>
    </div>
    <MediaPicker v-if="pick" @pick="onPick" @close="pick = ''" />
  </template>
</template>
