<template>
  <div class="gate-page">
    <div class="gate-card card">
      <div class="gate-brand">
        <div class="brand-badge">M</div>
        <div>
          <h1 class="brand-heading">Merchants</h1>
          <p class="brand-caption">Store System &amp; Dashboard</p>
        </div>
      </div>

      <h2 class="gate-title">Halo, {{ session.user?.name }}</h2>

      <template v-if="otherShift">
        <p class="gate-desc">
          Shift masih dipegang <strong>{{ otherShift.user.name }}</strong> sejak
          <strong>{{ formatDateTime(otherShift.opened_at) }}</strong>. Minta shift tersebut ditutup
          (atau admin menutup paksa) sebelum Anda mulai.
        </p>
        <div class="gate-actions">
          <button class="btn btn-secondary" :disabled="busy" @click="reload">Cek Lagi</button>
          <button class="btn btn-secondary" @click="doLogout">Keluar</button>
        </div>
      </template>

      <form v-else @submit.prevent="openShift">
        <p class="gate-desc">
          Buka shift untuk mulai bekerja. Penjualan, pesanan, dan laporan Anda dihitung terpisah
          mulai dari <strong>Rp 0</strong> sampai shift ditutup.
        </p>
        <div class="form-group">
          <label class="form-label" for="gate-cash">Modal awal kas di laci (Rp)</label>
          <input id="gate-cash" v-model.number="openingCash" type="number" class="form-input" min="0" required>
          <div class="quick-amounts">
            <button v-for="v in [0, 100000, 200000, 500000]" :key="v" type="button" class="btn btn-secondary btn-sm" @click="openingCash = v">{{ rupiah(v) }}</button>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="gate-note">Catatan (opsional)</label>
          <input id="gate-note" v-model="note" type="text" class="form-input" maxlength="255" placeholder="mis. Shift pagi">
        </div>
        <button type="submit" class="btn btn-primary gate-btn" :disabled="busy">
          {{ busy ? 'Membuka shift…' : 'Buka Shift & Mulai' }}
        </button>
        <button type="button" class="btn btn-secondary gate-btn" @click="doLogout">Keluar</button>
      </form>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { session, fetchShift, hasOwnShift, isAdmin, loadDashboard, logout } from '../store/session.js';
import { api } from '../api/client.js';
import { rupiah, formatDateTime } from '../utils/orders.js';
import { notify, notifySuccess } from '../store/alert.js';

const router = useRouter();
const openingCash = ref(0);
const note = ref('');
const busy = ref(false);

const otherShift = computed(() => (session.shift && !hasOwnShift() ? session.shift : null));

async function reload() {
  busy.value = true;
  await fetchShift();
  busy.value = false;
  if (hasOwnShift() || isAdmin()) router.replace('/overview');
}

onMounted(reload);

async function openShift() {
  busy.value = true;
  try {
    const res = await api.openShift({ opening_cash: Number(openingCash.value) || 0, note: note.value || null });
    session.shift = res.data;
    notifySuccess(res.message || 'Shift dibuka.');
    await loadDashboard();
    router.replace('/overview');
  } catch (e) {
    notify(e.data?.message || e.message);
    await fetchShift();
  } finally {
    busy.value = false;
  }
}

async function doLogout() {
  await logout();
  router.replace('/login');
}
</script>

<style scoped>
.gate-page {
  width: 100%;
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px 16px;
  box-sizing: border-box;
}

.gate-card {
  width: 100%;
  max-width: 440px;
  padding: 32px 28px;
}

.gate-brand {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 24px;
}

.brand-badge {
  width: 36px;
  height: 36px;
  border-radius: 8px;
  background-color: #09090b;
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 18px;
}

.brand-heading {
  font-size: 16px;
  font-weight: 700;
  margin: 0;
  text-transform: uppercase;
}

.brand-caption {
  font-size: 11px;
  color: #71717a;
  margin: 0;
}

.gate-title {
  font-size: 20px;
  font-weight: 600;
  margin: 0 0 8px;
}

.gate-desc {
  font-size: 13px;
  color: #52525b;
  line-height: 1.5;
  margin: 0 0 16px;
}

.quick-amounts {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 8px;
}

.gate-btn {
  width: 100%;
  margin-top: 8px;
  justify-content: center;
}

.gate-actions {
  display: flex;
  gap: 8px;
}
</style>
