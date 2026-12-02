<template>
  <section class="page-view active">
    <div class="section-header align-inline">
      <div>
        <h1 class="section-title">Laporan Karyawan</h1>
        <p class="section-subtitle" style="margin: 0;">
          {{ isAdmin() ? 'Laporan per karyawan — pilih karyawan untuk melihat shift-nya.' : 'Laporan shift Anda sendiri. Data karyawan lain tidak ikut.' }}
        </p>
      </div>
    </div>

    <div class="card report-toolbar">
      <label v-if="isAdmin()" class="form-label toolbar-field">
        Karyawan
        <select v-model="userId" class="form-select">
          <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }} ({{ u.role === 'admin' ? 'Admin' : 'Karyawan' }})</option>
        </select>
      </label>
      <label class="form-label toolbar-field">
        Bulan
        <input v-model="month" type="month" class="form-input">
      </label>
      <div style="flex: 1;"></div>
      <button class="btn btn-secondary btn-sm" :disabled="loading" @click="load">Muat Ulang</button>
    </div>

    <!-- Shift aktif milik user yang sedang dilihat -->
    <div v-if="activeShift" class="card active-shift">
      <div>
        <span class="badge badge-success"><span class="badge-dot"></span>Shift #{{ activeShift.id }} aktif</span>
        <h2 class="card-title" style="margin: 8px 0 4px;">{{ rupiah(activeShift.total_sales) }}</h2>
        <p class="font-caption caption">
          {{ activeShift.transaction_count }} transaksi · sejak {{ formatDateTime(activeShift.opened_at) }} ·
          kas seharusnya {{ rupiah(activeShift.expected_cash) }}
        </p>
      </div>
      <div v-if="canManageActive" style="display: flex; gap: 8px;">
        <button class="btn btn-secondary btn-sm" @click="session.shiftModal = 'cash'">Kas Masuk/Keluar</button>
        <button class="btn btn-primary btn-sm" @click="session.shiftModal = 'close'">Tutup Shift</button>
      </div>
    </div>

    <template v-if="report">
      <div class="metrics-grid" style="margin-top: var(--spacing-lg);">
        <div class="color-block-lime metric-panel">
          <div class="metric-header"><span class="metric-label">Total Penjualan</span></div>
          <div class="metric-value">{{ rupiah(report.summary.total_sales) }}</div>
          <div class="metric-footer"><span>{{ report.summary.transaction_count }} transaksi lunas</span></div>
        </div>
        <div class="color-block-lilac metric-panel">
          <div class="metric-header"><span class="metric-label">Jumlah Shift</span></div>
          <div class="metric-value">{{ report.summary.shift_count }}</div>
          <div class="metric-footer"><span>{{ report.summary.orders_count }} pesanan ditangani</span></div>
        </div>
        <div class="color-block-mint metric-panel">
          <div class="metric-header"><span class="metric-label">Penjualan Tunai</span></div>
          <div class="metric-value">{{ rupiah(report.summary.cash_sales) }}</div>
          <div class="metric-footer"><span>{{ report.summary.cancelled_count }} pesanan dibatalkan</span></div>
        </div>
        <div class="color-block-coral metric-panel">
          <div class="metric-header"><span class="metric-label">Total Selisih Kas</span></div>
          <div class="metric-value">{{ signed(report.summary.total_difference) }}</div>
          <div class="metric-footer"><span>{{ report.summary.shifts_with_difference }} shift ada selisih</span></div>
        </div>
      </div>

      <div class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Riwayat Shift — {{ report.user.name }}</h2>
        <p class="font-caption caption">Klik shift untuk melihat rincian pesanan, transaksi, dan kas.</p>
        <div class="table-wrapper">
          <table class="table">
            <thead>
              <tr>
                <th>Shift</th>
                <th>Waktu</th>
                <th class="num">Transaksi</th>
                <th class="num">Penjualan</th>
                <th class="num">Modal</th>
                <th class="num">Tunai</th>
                <th class="num">Kas +/−</th>
                <th class="num">Seharusnya</th>
                <th class="num">Fisik</th>
                <th class="num">Selisih</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="report.shifts.length === 0">
                <td colspan="10" class="empty">Belum ada shift pada bulan ini.</td>
              </tr>
              <template v-for="s in report.shifts" :key="s.id">
                <tr class="shift-row" :class="{ selected: detail?.id === s.id }" @click="openDetail(s.id)">
                  <td>
                    <strong>#{{ s.id }}</strong>
                    <span v-if="s.status === 'open'" class="badge badge-success" style="margin-left: 4px;">Aktif</span>
                  </td>
                  <td class="font-mono small">{{ dateLabel(s.opened_at) }} {{ time(s.opened_at) }}–{{ s.closed_at ? time(s.closed_at) : '…' }}</td>
                  <td class="num">{{ s.transaction_count }}</td>
                  <td class="num"><strong>{{ rupiah(s.total_sales) }}</strong></td>
                  <td class="num">{{ rupiah(s.opening_cash) }}</td>
                  <td class="num">{{ rupiah(s.cash_sales) }}</td>
                  <td class="num">+{{ rupiah(s.cash_in) }} / −{{ rupiah(s.cash_out) }}</td>
                  <td class="num">{{ rupiah(s.expected_cash) }}</td>
                  <td class="num">{{ s.closing_cash === null ? '-' : rupiah(s.closing_cash) }}</td>
                  <td class="num">
                    <span v-if="s.cash_difference === null">-</span>
                    <span v-else class="badge" :class="s.cash_difference === 0 ? 'badge-success' : 'badge-danger'">{{ signed(s.cash_difference) }}</span>
                  </td>
                </tr>
                <tr v-if="s.difference_reason" class="reason-row">
                  <td colspan="10">Alasan selisih: {{ s.difference_reason }}<span v-if="s.closed_by_name && s.closed_by_name !== s.user.name"> · ditutup oleh {{ s.closed_by_name }}</span></td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Detail satu shift -->
      <div v-if="detail" class="detail-grid">
        <div class="card">
          <h2 class="card-title">Pesanan Shift #{{ detail.id }}</h2>
          <p class="font-caption caption">
            {{ detail.orders_count }} pesanan · {{ detail.items_sold }} item terjual ·
            {{ detail.carried_in_count }} lanjutan masuk · {{ detail.carried_out_count }} diteruskan ke shift berikutnya
          </p>
          <table class="table compact">
            <tbody>
              <tr v-if="detail.orders.length === 0"><td class="empty">Belum ada pesanan.</td></tr>
              <tr v-for="o in detail.orders" :key="o.order_number">
                <td>
                  <strong class="font-mono">{{ o.order_number }}</strong>
                  <div class="font-caption caption">
                    {{ o.place }}
                    <span v-if="o.carried_in"> · lanjutan</span>
                    <span v-if="o.carried_out"> · diteruskan</span>
                  </div>
                </td>
                <td><span class="badge" :class="payClass(o.payment_status)">{{ PAY_LABEL[o.payment_status] || o.payment_status }}</span></td>
                <td class="num">{{ rupiah(o.total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="card">
          <h2 class="card-title">Transaksi Lunas</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="detail.payments.length === 0"><td class="empty">Belum ada transaksi.</td></tr>
              <tr v-for="p in detail.payments" :key="p.order_number + p.paid_at">
                <td>
                  <span class="font-mono">{{ p.order_number }}</span>
                  <div class="font-caption caption">{{ time(p.paid_at) }} · {{ p.method_label }}</div>
                </td>
                <td class="num">{{ rupiah(p.amount) }}</td>
              </tr>
            </tbody>
          </table>

          <h2 class="card-title" style="margin-top: 16px;">Kas Masuk / Keluar</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="detail.cash_movements.length === 0"><td class="empty">Tidak ada.</td></tr>
              <tr v-for="(m, i) in detail.cash_movements" :key="i">
                <td>{{ m.reason }}<div class="font-caption caption">{{ time(m.created_at) }} · {{ m.user_name }}</div></td>
                <td class="num" :style="{ color: m.type === 'out' ? 'var(--color-semantic-danger)' : 'inherit' }">
                  {{ m.type === 'out' ? '−' : '+' }}{{ rupiah(m.amount) }}
                </td>
              </tr>
            </tbody>
          </table>

          <h2 class="card-title" style="margin-top: 16px;">Menu Terlaris Shift</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="detail.top_items.length === 0"><td class="empty">Belum ada.</td></tr>
              <tr v-for="(t, i) in detail.top_items" :key="i">
                <td>{{ i + 1 }}. {{ t.name }}</td>
                <td class="num">{{ t.qty }} porsi</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </section>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { session, isAdmin, hasOwnShift, needsShift } from '../store/session.js';
import { api } from '../api/client.js';
import { rupiah, formatDateTime, PAY_LABEL } from '../utils/orders.js';
import { notify } from '../store/alert.js';

function localMonth(d = new Date()) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

const month = ref(localMonth());
const userId = ref(session.user?.id || null);
const users = ref([]);
const report = ref(null);
const detail = ref(null);
const loading = ref(false);

const activeShift = computed(() => (session.shift && session.shift.user.id === userId.value ? session.shift : null));
const canManageActive = computed(() => activeShift.value && (hasOwnShift() || isAdmin()));

async function loadUsers() {
  if (!isAdmin()) return;
  try {
    const res = await api.listUsers();
    users.value = res.data || [];
    // Admin jarang memegang shift: tampilkan karyawan pertama secara default.
    userId.value = users.value.find((u) => u.role === 'karyawan')?.id || users.value[0]?.id || null;
  } catch (e) {
    notify('Gagal memuat daftar karyawan: ' + e.message);
  }
}

async function load() {
  if (!session.loggedIn || !userId.value || needsShift()) return;
  loading.value = true;
  try {
    const params = { month: month.value };
    if (isAdmin()) params.user_id = userId.value;
    const res = await api.employeeReport(params);
    report.value = res.data;
    const keep = detail.value && report.value.shifts.some((s) => s.id === detail.value.id) ? detail.value.id : report.value.shifts[0]?.id;
    detail.value = null;
    if (keep) await openDetail(keep);
  } catch (e) {
    // SHIFT_REQUIRED sudah ditangani App.vue (alihkan ke halaman Buka Shift).
    if (e.code !== 'SHIFT_REQUIRED') notify('Gagal memuat laporan karyawan: ' + e.message);
  } finally {
    loading.value = false;
  }
}

async function openDetail(id) {
  try {
    const res = await api.getShift(id);
    detail.value = res.data;
  } catch (e) {
    notify('Gagal memuat detail shift: ' + e.message);
  }
}

watch([month, userId], load);
watch(() => session.user?.id, (id) => {
  if (!isAdmin() && id) userId.value = id;
});

const onShiftUpdated = () => load();

onMounted(async () => {
  await loadUsers();
  await load();
  window.addEventListener('mejaku:shift-updated', onShiftUpdated);
});

onBeforeUnmount(() => window.removeEventListener('mejaku:shift-updated', onShiftUpdated));

function payClass(s) {
  return s === 'paid' ? 'badge-success' : s === 'cancelled' || s === 'failed' || s === 'expired' ? 'badge-danger' : 'badge-warning';
}

function signed(v) {
  return `${v > 0 ? '+' : ''}${rupiah(v)}`;
}

function time(iso) {
  return iso ? new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '';
}

function dateLabel(iso) {
  return new Date(iso).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
}
</script>

<style scoped>
.report-toolbar {
  display: flex;
  align-items: flex-end;
  gap: var(--spacing-md);
  flex-wrap: wrap;
}

.toolbar-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 0;
}

.caption {
  color: #71717a;
  text-transform: none;
  letter-spacing: normal;
}

.active-shift {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: var(--spacing-md);
  flex-wrap: wrap;
  margin-top: var(--spacing-lg);
  background: var(--color-block-lime);
}

.num {
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.small {
  font-size: 12px;
}

td.empty {
  text-align: center;
  color: #71717a;
  padding: 20px;
}

.shift-row {
  cursor: pointer;
}

.shift-row:hover td,
.shift-row.selected td {
  background: var(--color-surface-soft);
}

.reason-row td {
  font-size: 12px;
  color: #b91c1c;
  padding-top: 0;
  border-top: none;
}

.detail-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
  gap: var(--spacing-lg);
  margin-top: var(--spacing-lg);
}

.table.compact {
  min-width: 0;
}

.table.compact td {
  padding: 8px 10px;
}
</style>
