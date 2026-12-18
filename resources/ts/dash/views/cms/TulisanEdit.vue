<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post, put, del } from '@/api';
import { can } from '../../session';
import { tgl, localInput, fromLocal } from '../../fmt';
import { act } from '../../list';
import { confirmBox } from '../../ui';
import Fields from '../../components/Fields.vue';
import MdEditor from '../../components/MdEditor.vue';
import MediaPicker from '../../components/MediaPicker.vue';
import Revisions from '../../components/Revisions.vue';
import GalleryEditor from '../../components/GalleryEditor.vue';
import { label } from '../../session';
const route = useRoute(); const router = useRouter();
const isNew = route.params.id === 'baru';
const p = ref<any>(null); const revs = ref<any[]>([]); const cover = ref<any>(null); const products = ref<any[]>([]); const pick = ref(false);
const ed = computed(() => can('cms.edit'));
const slugTouched = ref(!isNew);
const live = ref(false);
const gal = ref<any[]>([]); const ws = ref<any>(null); const wsList = ref<any[]>([]);
const isReport = computed(() => p.value?.kind === 'berita' && !!p.value?.workshop_id);
function slugify(s: string) { return s.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120); }
const listPath = computed(() => (p.value?.kind === 'halaman' ? '/cms/halaman' : p.value?.workshop_id ? '/cms/laporan' : '/cms/berita'));
const url = computed(() => (p.value?.kind === 'halaman' ? '/halaman/' : '/berita/') + (p.value?.slug || ''));
async function load() {
  [products.value, wsList.value] = await Promise.all([get('cms/products').then((r: any) => r.data), get('cms/workshops').then((r: any) => r.data)]);
  if (isNew) {
    p.value = reactive({ kind: route.query.kind === 'halaman' ? 'halaman' : 'berita', title: '', slug: '', excerpt: '', body: '', cover_media_id: null, product_id: null, workshop_id: null, show_stats: true, in_menu: false, seo_title: '', seo_description: '', status: 'draf', published_at: '' });
    if (route.query.workshop) await useWorkshop(Number(route.query.workshop), true);
    return;
  }
  const d = await get('cms/posts/' + route.params.id);
  cover.value = d.cover; revs.value = d.revisions || []; live.value = d.live; ws.value = d.workshop;
  gal.value = (d.gallery_media || []).map((g: any) => ({ ...g, caption: g.caption || '' }));
  const { gallery_media: _g, workshop: _w, ...rest } = d;
  p.value = reactive({ ...rest, show_stats: d.show_stats ?? true, published_at: localInput(d.published_at) });
}
/** Kaitkan ke workshop; untuk tulisan baru yang masih kosong, isi kerangka laporan dari data workshop. */
async function useWorkshop(id: number | null, fill = false) {
  p.value.workshop_id = id || null;
  if (!id) { ws.value = null; return; }
  const r: any = await get(`cms/workshops/${id}/draft`);
  ws.value = r.workshop;
  const empty = !p.value.title && !p.value.body;
  if (fill || empty) applyDraft(r.draft);
}
async function refill() {
  if (!p.value.workshop_id) return;
  if ((p.value.title || p.value.body) && !(await confirmBox('Isi ulang dari data workshop', 'Judul, ringkasan, dan isi akan diganti dengan kerangka laporan dari data workshop. Galeri foto tidak berubah.', 'Isi ulang'))) return;
  applyDraft((await get(`cms/workshops/${p.value.workshop_id}/draft`)).draft);
}
function applyDraft(d: any) {
  p.value.title = d.title; p.value.excerpt = d.excerpt; p.value.body = d.body;
  if (isNew) { p.value.slug = d.slug; slugTouched.value = false; }
}
watch(() => p.value?.title, (n) => { if (isNew && !slugTouched.value && n !== undefined) p.value.slug = slugify(n); });
watch(() => p.value?.slug, (s) => { if (isNew && p.value && s !== slugify(p.value.title || '')) slugTouched.value = true; });
function body(status?: string) { return { ...p.value, ...(status ? { status } : {}), published_at: p.value.published_at ? fromLocal(p.value.published_at) : null, gallery: gal.value.map((g) => ({ id: g.id, caption: g.caption || null })) }; }
async function save(status?: string) {
  const r: any = await act(() => (isNew ? post('cms/posts', body(status)) : put('cms/posts/' + p.value.id, body(status))), status === 'terbit' ? (p.value.published_at && new Date(fromLocal(p.value.published_at)) > new Date() ? 'Dijadwalkan terbit.' : 'Diterbitkan.') : status === 'draf' ? 'Ditarik dari situs.' : 'Perubahan disimpan.');
  if (r) { if (isNew) router.replace('/cms/tulisan/' + r.id).then(() => location.reload()); else load(); }
}
async function remove() { if (await confirmBox('Hapus', `"${p.value.title}" dan riwayatnya dihapus permanen.`, 'Hapus', true)) { if (await act(() => del('cms/posts/' + p.value.id), 'Dihapus.')) router.push(listPath.value); } }
function onPick(m: any) { cover.value = m; p.value.cover_media_id = m.id; pick.value = false; }
function setCover(m: any) { cover.value = m; p.value.cover_media_id = m.id; }
onMounted(load);
</script>
<template>
  <div v-if="!p" class="muted">Memuat…</div>
  <template v-else>
    <div class="head"><div><RouterLink :to="listPath" class="small">‹ {{ p.kind === 'halaman' ? 'Halaman informasi' : isReport ? 'Laporan workshop' : 'Berita' }}</RouterLink><h1>{{ isNew ? (p.kind === 'halaman' ? 'Halaman baru' : isReport ? 'Laporan workshop baru' : 'Berita baru') : p.title }}</h1><p v-if="!isNew" class="muted">{{ url }} · diubah {{ tgl(p.updated_at, true) }}</p></div>
      <div class="row">
        <a v-if="!isNew" :href="url" target="_blank" class="btn">{{ live ? 'Lihat di situs ↗' : 'Pratinjau ↗' }}</a>
        <template v-if="ed">
          <button class="btn" @click="save()">Simpan</button>
          <button v-if="p.status !== 'terbit'" class="btn primary" @click="save('terbit')">Terbitkan</button>
          <button v-else class="btn ghost" @click="save('draf')">Tarik dari situs</button>
        </template>
      </div></div>
    <p v-if="!isNew && p.status === 'terbit' && !live" class="notice warn small">Terjadwal: tampil otomatis pada {{ tgl(fromLocal(p.published_at), true) }}.</p>
    <p v-else-if="p.status !== 'terbit'" class="notice warn small">Draf: belum terlihat oleh pengunjung.</p>
    <div class="split">
      <div class="stack-cards">
        <div class="card">
          <Fields :model="p" :fields="[
            { k: 'title', l: 'Judul', req: true },
            { k: 'slug', l: 'Alamat (slug)', req: true, hint: url },
            { k: 'excerpt', l: p.kind === 'berita' ? 'Ringkasan' : 'Subjudul', t: 'textarea', hint: p.kind === 'berita' ? 'Tampil di kartu berita dan di bawah judul.' : '' },
          ]" />
        </div>
        <div class="card"><h3>Isi</h3><MdEditor v-model="p.body" :rows="22" /></div>
        <GalleryEditor v-if="p.kind === 'berita'" v-model="gal" :editable="ed" :cover-id="p.cover_media_id" @cover="setCover" />
      </div>
      <div class="stack-cards">
        <div class="card"><h3>Penerbitan</h3>
          <Fields :model="p" :fields="[
            ...(p.kind === 'berita' ? [{ k: 'published_at', l: 'Tanggal terbit', t: 'datetime' as const, hint: 'Kosong = saat diterbitkan. Isi tanggal mendatang untuk menjadwalkan.' }, { k: 'product_id', l: 'Produk terkait', t: 'select' as const, o: products.map((x) => ({ v: x.id, l: x.name })) }] : []),
            ...(p.kind === 'halaman' ? [{ k: 'in_menu', l: 'Menu', t: 'check' as const, hint: 'Tampil di kaki situs' }] : []),
          ]" />
        </div>
        <div v-if="p.kind === 'berita'" class="card ws-pick"><h3 style="margin:0">Laporan workshop</h3>
          <p class="small muted" style="margin:0">Kaitkan ke workshop agar tulisan tampil di halaman <b>Laporan kegiatan</b> lengkap dengan tanggal, tempat, dan angka capaian.</p>
          <select :value="p.workshop_id || ''" :disabled="!ed" @change="useWorkshop(Number(($event.target as HTMLSelectElement).value) || null)">
            <option value="">Bukan laporan workshop (berita umum)</option>
            <option v-for="w in wsList" :key="w.id" :value="w.id">{{ w.code }} · {{ w.name }} ({{ label('workshop', w.status) }}){{ w.reports && w.id !== p.workshop_id ? ' · sudah ada ' + w.reports + ' laporan' : '' }}</option>
          </select>
          <div v-if="ws" class="ws-sum">
            <b>{{ ws.name }}</b><br />{{ ws.dates }}<span v-if="ws.venue"> · {{ ws.venue }}</span><span v-if="ws.area"><br />{{ ws.area }}</span>
            <div class="ws-mini"><div><b>{{ ws.stats.peserta }}</b><span>guru hadir</span></div><div><b>{{ ws.stats.sekolah }}</b><span>sekolah</span></div><div><b>{{ ws.stats.sertifikat }}</b><span>sertifikat</span></div></div>
            <p v-if="!['berlangsung','selesai','dievaluasi'].includes(ws.status)" class="small bad-text" style="margin:8px 0 0">Workshop ini belum berlangsung.</p>
          </div>
          <label v-if="ws" class="row small"><input type="checkbox" v-model="p.show_stats" :disabled="!ed" /> Tampilkan angka capaian di situs</label>
          <button v-if="ws && ed" class="btn sm" type="button" @click="refill">Isi kerangka dari data workshop</button>
        </div>
        <div class="card"><h3>Gambar sampul</h3>
          <div class="hero-pick" @click="ed && (pick = true)"><img v-if="cover" :src="cover.url" :alt="cover.alt" /><span v-else>{{ ed ? '+ Pilih gambar' : 'Tanpa gambar' }}</span></div>
          <p v-if="!cover && gal.length" class="small muted">Atau klik <b>Jadikan sampul</b> pada salah satu foto galeri.</p>
          <div v-if="ed && cover" class="row gap-top"><button class="btn sm" @click="pick = true">Ganti</button><button class="btn sm ghost" @click="cover = null; p.cover_media_id = null">Lepas</button></div>
        </div>
        <div class="card"><h3>Mesin pencari</h3><Fields :model="p" :fields="[{ k: 'seo_title', l: 'Judul halaman', hint: 'Kosong = judul' }, { k: 'seo_description', l: 'Deskripsi', t: 'textarea', hint: 'Kosong = ringkasan' }]" /></div>
        <Revisions v-if="!isNew" type="post" :id="p.id" :rows="revs" :can-edit="ed" @restored="load" />
        <button v-if="ed && !isNew && p.status !== 'terbit'" class="btn ghost danger" @click="remove">Hapus</button>
      </div>
    </div>
    <MediaPicker v-if="pick" @pick="onPick" @close="pick = false" />
  </template>
</template>
