import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './dash/App.vue';
import { loadMe } from './dash/session';
import '../css/app.css';
import '../css/hub.css';

const views = import.meta.glob('./dash/views/**/*.vue');
const V = (n: string) => views[`./dash/views/${n}.vue`];
const router = createRouter({
  history: createWebHistory('/app/'),
  routes: [
    { path: '/', component: V('Beranda') },
    { path: '/program', component: V('Programs') },
    { path: '/program/:id', component: V('ProgramDetail') },
    { path: '/workshop', component: V('Workshops') },
    { path: '/workshop/:id', component: V('WorkshopDetail') },
    { path: '/rooming/:id', component: V('Rooming') },
    { path: '/verifikasi', component: V('Verifikasi') },
    { path: '/sekolah', component: V('Schools') },
    { path: '/sekolah/:id', component: V('SchoolDetail') },
    { path: '/guru', component: V('Teachers') },
    { path: '/guru/:id', component: V('TeacherDetail') },
    { path: '/wilayah', component: V('Regions') },
    { path: '/organisasi', component: V('Organizations') },
    { path: '/peta', component: V('Peta') },
    { path: '/aktivitas', component: V('Aktivitas') },
    { path: '/perangkat', component: V('Perangkat') },
    { path: '/materi', component: V('Materi') },
    { path: '/paket', component: V('Paket') },
    { path: '/kontrak', component: V('Kontrak') },
    { path: '/kontrak/:id', component: V('KontrakDetail') },
    { path: '/tagihan', component: V('Tagihan') },
    { path: '/tagihan/:id', component: V('TagihanDetail') },
    { path: '/pembayaran', component: V('Pembayaran') },
    { path: '/alert', component: V('Alert') },
    { path: '/tugas', component: V('Tugas') },
    { path: '/tiket', component: V('Tiket') },
    { path: '/laporan', component: V('Laporan') },
    { path: '/cms', component: V('cms/Situs') },
    { path: '/cms/produk', component: V('cms/Produk') },
    { path: '/cms/produk/:id', component: V('cms/ProdukEdit') },
    { path: '/cms/berita', component: V('cms/Tulisan') },
    { path: '/cms/halaman', component: V('cms/Tulisan') },
    { path: '/cms/laporan', component: V('cms/Tulisan') },
    { path: '/cms/tulisan/:id', component: V('cms/TulisanEdit') },
    { path: '/cms/media', component: V('cms/Media') },
    { path: '/cms/pesan', component: V('cms/Pesan') },
    { path: '/admin/pengguna', component: V('admin/Pengguna') },
    { path: '/admin/pejabat', component: V('admin/Pejabat') },
    { path: '/admin/perjanjian', component: V('admin/Perjanjian') },
    { path: '/admin/integrasi', component: V('admin/Integrasi') },
    { path: '/admin/pengaturan', component: V('admin/Pengaturan') },
    { path: '/admin/audit', component: V('admin/Audit') },
    { path: '/akun', component: V('Akun') },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
  scrollBehavior: (_to, _from, saved) => saved || { top: 0 },
});

loadMe().then(() => createApp(App, { portal: 'app' }).use(router).mount('#app')).catch(() => { window.location.href = '/masuk'; });
