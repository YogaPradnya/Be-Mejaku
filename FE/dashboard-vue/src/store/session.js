/** Status sesi login + data API (dibagi ke semua view). */
import { reactive } from 'vue';
import { api, setToken, isLoggedIn } from '../api/client.js';

const LS_USER = 'mejaku_admin_user';

function cachedUser() {
  try {
    return JSON.parse(localStorage.getItem(LS_USER) || 'null');
  } catch (e) {
    return null;
  }
}

export const session = reactive({
  loggedIn: false,
  apiOnline: false,
  // Profil disimpan di localStorage agar guard router tahu role sebelum /auth/me selesai.
  user: cachedUser(),
  shift: null,
  // true setelah status shift pernah diambil dari backend (dipakai guard router).
  shiftLoaded: false,
  // 'open' | 'close' | null — modal shift global di App.vue.
  shiftModal: null,
  apiOrders: [],
  stats: null,
  storeOpen: true,
  sidebarOpen: false,
  sidebarCollapsed: false,
  globalSearch: ''
});

export function isAdmin() {
  return session.user?.role === 'admin';
}

/** Shift aktif dipegang user yang sedang login. */
export function hasOwnShift() {
  return !!(session.shift && session.user && session.shift.user.id === session.user.id);
}

/** Karyawan wajib membuka shift dulu sebelum memakai dashboard. */
export function needsShift() {
  return !!session.user && !isAdmin() && !hasOwnShift();
}

export function setUser(user) {
  session.user = user || null;
  if (user) localStorage.setItem(LS_USER, JSON.stringify(user));
  else localStorage.removeItem(LS_USER);
}

export async function checkSession() {
  if (!isLoggedIn()) {
    session.loggedIn = false;
    session.apiOnline = false;
    setUser(null);
    return;
  }
  try {
    const me = await api.me();
    setUser(me.data);
    session.loggedIn = true;
    await loadDashboard();
  } catch (e) {
    setToken('');
    setUser(null);
    session.loggedIn = false;
    session.apiOnline = false;
  }
}

/** Muat data awal dashboard setelah login / reload halaman. */
export async function loadDashboard() {
  await refreshApi();
  if (!needsShift()) await fetchStore();
}

export async function fetchStore() {
  try {
    const res = await api.getStoreStatus();
    session.storeOpen = !!res.data.is_open;
  } catch (e) { /* biarkan status terakhir */ }
}

export async function fetchShift() {
  try {
    const res = await api.currentShift();
    session.shift = res.data || null;
    session.shiftLoaded = true;
  } catch (e) { /* biarkan status terakhir */ }
}

export async function refreshApi() {
  await fetchShift();
  if (needsShift()) {
    // Backend menolak (SHIFT_REQUIRED) sampai karyawan membuka shift.
    session.apiOrders = [];
    session.stats = null;
    return;
  }
  try {
    const [ordersRes, statsRes] = await Promise.all([api.listOrders(), api.getStats()]);
    session.apiOrders = ordersRes.data || [];
    session.stats = statsRes.data || null;
    session.apiOnline = true;
  } catch (e) {
    if (e && e.code === 'UNAUTHENTICATED') {
      setToken('');
      setUser(null);
      session.loggedIn = false;
    }
    session.apiOnline = false;
  }
}

export async function logout() {
  // Header token sudah dibaca saat request dibuat, jadi sesi lokal bisa langsung
  // dibersihkan tanpa menunggu server (pindah ke login terasa instan).
  api.logout().catch(() => { /* token tetap dibuang lokal */ });
  setToken('');
  setUser(null);
  session.loggedIn = false;
  session.apiOnline = false;
  session.apiOrders = [];
  session.stats = null;
  session.shift = null;
  session.shiftLoaded = false;
}
