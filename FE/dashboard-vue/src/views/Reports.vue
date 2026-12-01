<template>
  <section class="page-view active">
    <div class="section-header align-inline">
      <h1 class="section-title">Laporan Keuangan</h1>
      <div class="tab-group">
        <button class="tab-btn" :class="{ active: tab === 'daily' }" @click="tab = 'daily'">Harian</button>
        <button class="tab-btn" :class="{ active: tab === 'monthly' }" @click="tab = 'monthly'">Bulanan</button>
      </div>
    </div>

    <div class="card report-toolbar">
      <label v-if="tab === 'daily'" class="form-label toolbar-field">
        Tanggal
        <input v-model="date" type="date" class="form-input" :max="today">
      </label>
      <label v-else class="form-label toolbar-field">
        Bulan
        <input v-model="month" type="month" class="form-input" :max="today.slice(0, 7)">
      </label>
      <div class="font-caption" style="color: #71717a; flex: 1;">
        {{ tab === 'daily'
          ? 'Gabungan semua shift + transaksi di luar shift pada tanggal ini (berdasarkan waktu lunas).'
          : 'Rangkuman seluruh laporan harian dalam satu bulan.' }}
      </div>
      <button class="btn btn-secondary btn-sm" :disabled="loading" @click="load">Muat Ulang</button>
      <button class="btn btn-primary btn-sm" :disabled="exporting || !report" @click="exportExcel">
        {{ exporting ? 'Menyiapkan...' : 'Export Excel' }}
      </button>
    </div>

    <div v-if="loading && !report" class="card" style="color: #71717a;">Memuat laporan…</div>

    <template v-else-if="report">
      <div class="metrics-grid" style="margin-top: var(--spacing-lg);">
        <div class="color-block-lime metric-panel">
          <div class="metric-header"><span class="metric-label">Total Pendapatan</span></div>
          <div class="metric-value">{{ rupiah(s.total_sales) }}</div>
          <div class="metric-footer"><span>{{ s.transaction_count }} transaksi lunas</span></div>
        </div>
        <div class="color-block-lilac metric-panel">
          <div class="metric-header"><span class="metric-label">{{ tab === 'daily' ? 'Rata-rata / Transaksi' : 'Rata-rata / Hari Aktif' }}</span></div>
          <div class="metric-value">{{ rupiah(tab === 'daily' ? s.average_transaction : s.average_per_day) }}</div>
          <div class="metric-footer">
            <span v-if="tab === 'daily'">{{ report.shifts.length }} shift tercatat</span>
            <span v-else>{{ s.active_days }} hari berjualan</span>
          </div>
        </div>
        <div class="color-block-mint metric-panel">
          <div class="metric-header"><span class="metric-label">Tunai / Non-Tunai</span></div>
          <div class="metric-value" style="font-size: 22px;">{{ rupiah(s.cash_sales) }}</div>
          <div class="metric-footer"><span>Non-tunai {{ rupiah(s.non_cash_sales) }}</span></div>
        </div>
        <div class="color-block-coral metric-panel">
          <div class="metric-header"><span class="metric-label">Diskon / Layanan / Pajak</span></div>
          <div class="metric-value" style="font-size: 22px;">{{ rupiah(s.discount) }}</div>
          <div class="metric-footer"><span>Layanan {{ rupiah(s.service_fee) }} · Pajak {{ rupiah(s.tax) }}</span></div>
        </div>
      </div>

      <!-- Harian: per shift -->
      <div v-if="tab === 'daily'" class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Penjualan per Shift</h2>
        <div class="table-wrapper">
          <table class="table">
            <thead>
              <tr>
                <th>Shift</th>
                <th>Karyawan</th>
                <th>Jam</th>
                <th class="num">Transaksi</th>
                <th class="num">Penjualan</th>
                <th class="num">Tunai</th>
                <th class="num">Modal Awal</th>
                <th class="num">Uang Fisik</th>
                <th class="num">Selisih Kas</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="report.shifts.length === 0">
                <td colspan="9" class="empty">Belum ada shift maupun transaksi pada tanggal ini.</td>
              </tr>
              <tr v-for="row in report.shifts" :key="row.label">
                <td><strong>{{ row.label }}</strong></td>
                <td>{{ row.user_name || '-' }}</td>
                <td class="font-mono" style="font-size: 12px;">
                  <template v-if="row.opened_at">
                    {{ time(row.opened_at) }} – {{ row.closed_at ? time(row.closed_at) : '' }}
                    <span v-if="row.status === 'open'" class="badge badge-success">Aktif</span>
                  </template>
                  <span v-else class="font-caption">Pembayaran saat tidak ada shift</span>
                </td>
                <td class="num">{{ row.transaction_count }}</td>
                <td class="num"><strong>{{ rupiah(row.total_sales) }}</strong></td>
                <td class="num">{{ rupiah(row.cash_sales) }}</td>
                <td class="num">{{ row.opening_cash === null ? '-' : rupiah(row.opening_cash) }}</td>
                <td class="num">{{ row.closing_cash === null ? '-' : rupiah(row.closing_cash) }}</td>
                <td class="num">
                  <span v-if="row.cash_difference === null">-</span>
                  <span v-else class="badge" :class="row.cash_difference === 0 ? 'badge-success' : 'badge-danger'">
                    {{ row.cash_difference > 0 ? '+' : '' }}{{ rupiah(row.cash_difference) }}
                  </span>
                </td>
              </tr>
            </tbody>
            <tfoot v-if="report.shifts.length">
              <tr>
                <td colspan="3"><strong>Total Harian</strong></td>
                <td class="num"><strong>{{ s.transaction_count }}</strong></td>
                <td class="num"><strong>{{ rupiah(s.total_sales) }}</strong></td>
                <td class="num"><strong>{{ rupiah(s.cash_sales) }}</strong></td>
                <td colspan="3"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <!-- Bulanan: per hari -->
      <div v-else class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Rekap Harian</h2>
        <p class="font-caption" style="color: #71717a;">Klik tanggal untuk membuka laporan harian.</p>
        <div class="table-wrapper">
          <table class="table">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th class="num">Shift</th>
                <th class="num">Transaksi</th>
                <th class="num">Pendapatan</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="d in report.days"
                :key="d.date"
                class="day-row"
                :class="{ empty: d.transaction_count === 0 }"
                @click="openDay(d.date)"
              >
                <td>{{ dayLabel(d.date) }}</td>
                <td class="num">{{ d.shift_count }}</td>
                <td class="num">{{ d.transaction_count }}</td>
                <td class="num"><strong>{{ rupiah(d.total_sales) }}</strong></td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <td><strong>Total Bulan</strong></td>
                <td></td>
                <td class="num"><strong>{{ s.transaction_count }}</strong></td>
                <td class="num"><strong>{{ rupiah(s.total_sales) }}</strong></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <div class="report-grid">
        <div class="card">
          <h2 class="card-title">Per Metode Bayar</h2>
          <table class="table">
            <tbody>
              <tr v-if="report.by_method.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="m in report.by_method" :key="m.method">
                <td>{{ m.label }} <span class="font-caption">({{ m.count }}x)</span></td>
                <td class="num">{{ rupiah(m.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Dine In vs Take Away</h2>
          <table class="table">
            <tbody>
              <tr v-if="report.by_delivery_type.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="d in report.by_delivery_type" :key="d.type">
                <td>{{ d.label }} <span class="font-caption">({{ d.count }}x)</span></td>
                <td class="num">{{ rupiah(d.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Menu Terlaris</h2>
          <table class="table">
            <tbody>
              <tr v-if="report.top_items.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="(t, i) in report.top_items" :key="t.menu_item_id">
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
import { computed, ref, watch } from 'vue';
import { session } from '../store/session.js';
import { api } from '../api/client.js';
import { rupiah } from '../utils/orders.js';
import { notify } from '../store/alert.js';

function localDate(d = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

const today = localDate();
const tab = ref('daily');
const date = ref(today);
const month = ref(today.slice(0, 7));
const report = ref(null);
const loading = ref(false);
const exporting = ref(false);

const s = computed(() => report.value?.summary || {});

async function load() {
  if (!session.loggedIn) return;
  loading.value = true;
  try {
    const res = tab.value === 'daily'
      ? await api.dailyReport(date.value)
      : await api.monthlyReport(month.value);
    report.value = res.data;
  } catch (e) {
    notify('Gagal memuat laporan: ' + e.message);
  } finally {
    loading.value = false;
  }
}

watch([tab, date, month, () => session.loggedIn], () => {
  report.value = null;
  load();
}, { immediate: true });

function openDay(day) {
  date.value = day;
  tab.value = 'daily';
}

async function exportExcel() {
  exporting.value = true;
  try {
    if (tab.value === 'daily') await api.exportDailyReport(date.value);
    else await api.exportMonthlyReport(month.value);
  } catch (e) {
    notify('Gagal export laporan: ' + e.message);
  } finally {
    exporting.value = false;
  }
}

function time(iso) {
  return new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
}

function dayLabel(d) {
  return new Date(`${d}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short' });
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

.report-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: var(--spacing-lg);
  margin-top: var(--spacing-lg);
}

.report-grid .table {
  /* .table global punya min-width 660px; kartu rincian lebih sempit. */
  min-width: 0;
}

.num {
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

td.empty {
  text-align: center;
  color: #71717a;
  padding: 20px;
}

tfoot td {
  background: var(--color-surface-soft);
}

.day-row {
  cursor: pointer;
}

.day-row:hover td {
  background: var(--color-surface-soft);
}

.day-row.empty td {
  color: #a1a1aa;
}
</style>
