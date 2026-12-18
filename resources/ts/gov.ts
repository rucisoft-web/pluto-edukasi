import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './dash/App.vue';
import { loadMe } from './dash/session';
import '../css/app.css';
import '../css/hub.css';

const router = createRouter({
  history: createWebHistory('/pemerintah/'),
  routes: [
    { path: '/', component: () => import('./gov/Ringkasan.vue') },
    { path: '/peta', component: () => import('./gov/Peta.vue') },
    { path: '/sekolah', component: () => import('./gov/Sekolah.vue') },
    { path: '/sekolah/:id', component: () => import('./gov/SekolahDetail.vue') },
    { path: '/guru', component: () => import('./gov/Guru.vue') },
    { path: '/tindak-lanjut', component: () => import('./gov/TindakLanjut.vue') },
    { path: '/laporan', component: () => import('./dash/views/Laporan.vue') },
    { path: '/akun', component: () => import('./dash/views/Akun.vue') },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
  scrollBehavior: (_to, _from, saved) => saved || { top: 0 },
});

loadMe().then(() => createApp(App, { portal: 'gov' }).use(router).mount('#app')).catch(() => { window.location.href = '/masuk'; });
