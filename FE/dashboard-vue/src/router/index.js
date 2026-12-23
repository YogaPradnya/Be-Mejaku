import { createRouter, createWebHashHistory } from 'vue-router';
import Overview from '../views/Overview.vue';
import Orders from '../views/Orders.vue';
import Stock from '../views/Stock.vue';
import MenuManagement from '../views/MenuManagement.vue';
import Tables from '../views/Tables.vue';
import Promos from '../views/Promos.vue';
import Payments from '../views/Payments.vue';
import Reports from '../views/Reports.vue';
import Payroll from '../views/Payroll.vue';
import EmployeeReport from '../views/EmployeeReport.vue';
import Users from '../views/Users.vue';
import ShiftGate from '../views/ShiftGate.vue';

import CustomerOrder from '../views/CustomerOrder.vue';
import Login from '../views/Login.vue';
import { isLoggedIn } from '../api/client.js';
import { session, isAdmin, needsShift, fetchShift } from '../store/session.js';

const routes = [
  {
    path: '/',
    redirect: () => (isLoggedIn() ? '/overview' : '/login')
  },
  { path: '/login', name: 'login', component: Login, meta: { title: 'Masuk Akun', public: true } },
  { path: '/pesan/:code', name: 'customer-order', component: CustomerOrder, meta: { title: 'Pesan di Meja', public: true } },
  { path: '/shift', name: 'shift', component: ShiftGate, meta: { title: 'Buka Shift', bare: true } },
  { path: '/overview', name: 'overview', component: Overview, meta: { title: 'Ringkasan' } },
  { path: '/orders', name: 'orders', component: Orders, meta: { title: 'Pesanan' } },
  { path: '/stock', name: 'stock', component: Stock, meta: { title: 'Stok Barang' } },
  { path: '/menu-management', name: 'menu-management', component: MenuManagement, meta: { title: 'Kelola Menu', adminOnly: true } },
  { path: '/tables', name: 'tables', component: Tables, meta: { title: 'Kelola Meja' } },
  { path: '/promos', name: 'promos', component: Promos, meta: { title: 'Kelola Promo', adminOnly: true } },
  { path: '/payments', name: 'payments', component: Payments, meta: { title: 'Kasir & Pembayaran' } },
  { path: '/reports', name: 'reports', component: Reports, meta: { title: 'Laporan Keuangan', adminOnly: true } },
  { path: '/payroll', name: 'payroll', component: Payroll, meta: { title: 'Gaji Operasional', adminOnly: true } },
  { path: '/employee-report', name: 'employee-report', component: EmployeeReport, meta: { title: 'Laporan Karyawan' } },
  { path: '/users', name: 'users', component: Users, meta: { title: 'Kelola Karyawan', adminOnly: true } }
];

// Hash history agar hasil build tetap jalan dari file/preview statis.
const router = createRouter({ history: createWebHashHistory(), routes });

router.beforeEach(async (to, from, next) => {
  const loggedIn = isLoggedIn();

  // Jika sudah login dan mencoba mengakses halaman login, alihkan ke dashboard overview
  if (to.name === 'login' && loggedIn) {
    return next({ path: '/overview' });
  }

  // Jika rute memerlukan autentikasi (bukan public) dan belum login, lempar ke /login
  if (!to.meta.public && !loggedIn) {
    return next({
      path: '/login',
      query: to.fullPath && to.fullPath !== '/' ? { redirect: to.fullPath } : {}
    });
  }

  if (to.meta.public) return next();

  // Karyawan wajib membuka shift dulu sebelum mengakses dashboard.
  if (!session.shiftLoaded) await fetchShift();
  if (needsShift() && to.name !== 'shift') {
    return next({ name: 'shift' });
  }
  if (!needsShift() && to.name === 'shift' && session.user) {
    return next({ path: '/overview' });
  }

  // Halaman kelola menu/promo/karyawan & laporan keuangan khusus admin (backend juga menolak 403).
  if (to.meta.adminOnly && !isAdmin()) {
    return next({ path: '/overview' });
  }

  next();
});

export default router;
