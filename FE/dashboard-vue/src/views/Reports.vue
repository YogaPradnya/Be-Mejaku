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
      <div class="caption" style="flex: 1;">
        {{ tab === 'daily'
          ? 'Gabungan semua shift + transaksi di luar shift pada tanggal ini (berdasarkan waktu lunas).'
          : 'Rangkuman seluruh laporan harian dalam satu bulan.' }}
      </div>
      <button class="btn btn-secondary btn-sm" :disabled="loading" @click="load">Muat Ulang</button>
      <button class="btn btn-primary btn-sm" :disabled="exporting || !report" @click="exportExcel">
        {{ exporting ? 'Menyiapkan...' : 'Export Excel' }}
      </button>
    </div>

    <div v-if="loading && !report" class="card caption">Memuat laporan…</div>

    <template v-else-if="report">
      <!-- KPI -->
      <div class="metrics-grid" style="margin-top: var(--spacing-lg);">
        <div class="color-block-lime metric-panel">
          <div class="metric-header"><span class="metric-label">Total Diterima</span></div>
          <div class="metric-value">{{ rupiah(s.total_sales) }}</div>
          <div class="metric-footer"><span>{{ s.transaction_count }} transaksi · rata-rata {{ rupiah(s.average_transaction) }}</span></div>
        </div>
        <div class="color-block-lilac metric-panel">
          <div class="metric-header"><span class="metric-label">Penjualan Bersih</span></div>
          <div class="metric-value">{{ rupiah(s.net_sales) }}</div>
          <div class="metric-footer"><span>{{ s.items_sold }} item terjual</span></div>
        </div>
        <div class="color-block-mint metric-panel">
          <div class="metric-header"><span class="metric-label">Kas Seharusnya di Laci</span></div>
          <div class="metric-value">{{ rupiah(drawer.totals.expected_cash) }}</div>
          <div class="metric-footer"><span>{{ drawer.totals.shift_count }} shift · {{ drawer.totals.open_shift_count }} masih aktif</span></div>
        </div>
        <div class="color-block-coral metric-panel">
          <div class="metric-header"><span class="metric-label">Selisih Kas</span></div>
          <div class="metric-value">{{ signed(drawer.totals.cash_difference) }}</div>
          <div class="metric-footer"><span>{{ drawer.totals.shifts_with_difference }} shift ada selisih</span></div>
        </div>
      </div>

      <div class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Keuntungan Bersih Owner</h2>
        <p class="caption">Total diterima dikurangi gaji bersih karyawan, asuransi, dan biaya operasional.</p>
        <table class="table compact">
          <tbody>
            <tr><td>Total diterima</td><td class="num">{{ rupiah(owner.total_sales) }}</td></tr>
            <tr><td>− Gaji bersih karyawan</td><td class="num minus">{{ rupiah(owner.net_salary) }}</td></tr>
            <tr><td>− Asuransi / BPJS</td><td class="num minus">{{ rupiah(owner.insurance) }}</td></tr>
            <tr><td>− Biaya operasional</td><td class="num minus">{{ rupiah(owner.operational_cost) }}</td></tr>
            <tr class="total-row"><td>Keuntungan bersih</td><td class="num">{{ rupiah(owner.net_profit) }}</td></tr>
            <tr><td>Risiko potongan gaji</td><td class="num">{{ rupiah(owner.deduction_risk) }}</td></tr>
          </tbody>
        </table>
        <table v-if="report.payroll?.expenses?.length" class="table compact" style="margin-top: var(--spacing-md);">
          <thead>
            <tr><th>Biaya operasional</th><th>Kategori</th><th class="num">Jumlah</th></tr>
          </thead>
          <tbody>
            <tr v-for="item in report.payroll.expenses" :key="item.id">
              <td>{{ item.title }}<div class="caption">{{ item.date }} · {{ item.note || 'tanpa catatan' }}</div></td>
              <td>{{ item.category_label || 'Lainnya' }}</td>
              <td class="num">{{ rupiah(item.amount) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Ringkasan penjualan & rekonsiliasi kas -->
      <div class="two-col">
        <div class="card">
          <h2 class="card-title">Ringkasan Penjualan</h2>
          <table class="table compact">
            <tbody>
              <tr><td>Penjualan kotor (subtotal menu)</td><td class="num">{{ rupiah(s.gross_sales) }}</td></tr>
              <tr><td>− Diskon promo</td><td class="num minus">{{ rupiah(s.discount) }}</td></tr>
              <tr class="total-row"><td>Penjualan bersih</td><td class="num">{{ rupiah(s.net_sales) }}</td></tr>
              <tr><td>+ Biaya layanan</td><td class="num">{{ rupiah(s.service_fee) }}</td></tr>
              <tr><td>+ Pajak</td><td class="num">{{ rupiah(s.tax) }}</td></tr>
              <tr class="total-row"><td>Total diterima</td><td class="num">{{ rupiah(s.total_sales) }}</td></tr>
              <tr><td>Tunai</td><td class="num">{{ rupiah(s.cash_sales) }}</td></tr>
              <tr><td>Non-tunai (QRIS/VA/e-wallet)</td><td class="num">{{ rupiah(s.non_cash_sales) }}</td></tr>
              <tr><td>Pesanan dibatalkan</td><td class="num">{{ s.cancelled_count }}× · {{ rupiah(s.cancelled_amount) }}</td></tr>
              <tr><td>Pesanan belum dibayar</td><td class="num">{{ s.unpaid_count }}× · {{ rupiah(s.unpaid_amount) }}</td></tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Rekonsiliasi Kas (Laci)</h2>
          <table class="table compact">
            <tbody>
              <tr><td>Modal awal semua shift</td><td class="num">{{ rupiah(drawer.totals.opening_cash) }}</td></tr>
              <tr><td>+ Penjualan tunai</td><td class="num">{{ rupiah(drawer.totals.cash_sales) }}</td></tr>
              <tr><td>+ Kas masuk</td><td class="num">{{ rupiah(drawer.totals.cash_in) }}</td></tr>
              <tr><td>− Kas keluar</td><td class="num minus">{{ rupiah(drawer.totals.cash_out) }}</td></tr>
              <tr class="total-row"><td>= Kas seharusnya</td><td class="num">{{ rupiah(drawer.totals.expected_cash) }}</td></tr>
              <tr><td>Uang fisik (shift sudah ditutup)</td><td class="num">{{ rupiah(drawer.totals.closing_cash) }}</td></tr>
              <tr class="total-row">
                <td>Selisih kas</td>
                <td class="num"><span class="badge" :class="drawer.totals.cash_difference === 0 ? 'badge-success' : 'badge-danger'">{{ signed(drawer.totals.cash_difference) }}</span></td>
              </tr>
              <tr v-if="drawer.outside_shift.transaction_count">
                <td>Transaksi di luar shift</td>
                <td class="num">{{ drawer.outside_shift.transaction_count }}× · {{ rupiah(drawer.outside_shift.total_sales) }}</td>
              </tr>
            </tbody>
          </table>
          <p v-if="drawer.totals.open_shift_count" class="caption" style="margin: 8px 0 0;">
            Shift yang masih aktif belum punya uang fisik, jadi selisihnya belum dihitung.
          </p>
        </div>
      </div>

      <!-- Per shift -->
      <div class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Rekonsiliasi per Shift</h2>
        <div class="table-wrapper">
          <table class="table">
            <thead>
              <tr>
                <th>Shift</th>
                <th>Karyawan</th>
                <th>Waktu</th>
                <th class="num">Trx</th>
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
              <tr v-if="drawer.shifts.length === 0">
                <td colspan="11" class="empty">Belum ada shift pada periode ini.</td>
              </tr>
              <template v-for="row in drawer.shifts" :key="row.id">
                <tr>
                  <td><strong>#{{ row.id }}</strong> <span v-if="row.status === 'open'" class="badge badge-success">Aktif</span></td>
                  <td>{{ row.user.name }}</td>
                  <td class="font-mono small">{{ dateTime(row.opened_at) }} – {{ row.closed_at ? time(row.closed_at) : '…' }}</td>
                  <td class="num">{{ row.transaction_count }}</td>
                  <td class="num"><strong>{{ rupiah(row.total_sales) }}</strong></td>
                  <td class="num">{{ rupiah(row.opening_cash) }}</td>
                  <td class="num">{{ rupiah(row.cash_sales) }}</td>
                  <td class="num">+{{ rupiah(row.cash_in) }} / −{{ rupiah(row.cash_out) }}</td>
                  <td class="num">{{ rupiah(row.expected_cash) }}</td>
                  <td class="num">{{ row.closing_cash === null ? '-' : rupiah(row.closing_cash) }}</td>
                  <td class="num">
                    <span v-if="row.cash_difference === null">-</span>
                    <span v-else class="badge" :class="row.cash_difference === 0 ? 'badge-success' : 'badge-danger'">{{ signed(row.cash_difference) }}</span>
                  </td>
                </tr>
                <tr v-if="row.difference_reason || (row.closed_by_name && row.closed_by_name !== row.user.name)" class="reason-row">
                  <td colspan="11">
                    <span v-if="row.difference_reason">Alasan selisih: {{ row.difference_reason }}</span>
                    <span v-if="row.closed_by_name && row.closed_by_name !== row.user.name"> · ditutup paksa oleh {{ row.closed_by_name }}</span>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Bulanan: rekap per hari -->
      <div v-if="tab === 'monthly'" class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Rekap Harian</h2>
        <p class="caption">Klik tanggal untuk membuka laporan harian.</p>
        <div class="table-wrapper">
          <table class="table">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th class="num">Shift</th>
                <th class="num">Trx</th>
                <th class="num">Kotor</th>
                <th class="num">Diskon</th>
                <th class="num">Diterima</th>
                <th class="num">Tunai</th>
                <th class="num">Non-Tunai</th>
                <th class="num">Modal</th>
                <th class="num">Selisih</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="d in report.days" :key="d.date" class="day-row" :class="{ empty: d.transaction_count === 0 && d.shift_count === 0 }" @click="openDay(d.date)">
                <td>{{ dayLabel(d.date) }}</td>
                <td class="num">{{ d.shift_count }}</td>
                <td class="num">{{ d.transaction_count }}</td>
                <td class="num">{{ rupiah(d.gross_sales) }}</td>
                <td class="num">{{ rupiah(d.discount) }}</td>
                <td class="num"><strong>{{ rupiah(d.total_sales) }}</strong></td>
                <td class="num">{{ rupiah(d.cash_sales) }}</td>
                <td class="num">{{ rupiah(d.non_cash_sales) }}</td>
                <td class="num">{{ rupiah(d.opening_cash) }}</td>
                <td class="num">{{ signed(d.cash_difference) }}</td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <td><strong>Total Bulan</strong></td>
                <td class="num">{{ drawer.totals.shift_count }}</td>
                <td class="num">{{ s.transaction_count }}</td>
                <td class="num">{{ rupiah(s.gross_sales) }}</td>
                <td class="num">{{ rupiah(s.discount) }}</td>
                <td class="num"><strong>{{ rupiah(s.total_sales) }}</strong></td>
                <td class="num">{{ rupiah(s.cash_sales) }}</td>
                <td class="num">{{ rupiah(s.non_cash_sales) }}</td>
                <td class="num">{{ rupiah(drawer.totals.opening_cash) }}</td>
                <td class="num">{{ signed(drawer.totals.cash_difference) }}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <!-- Rincian -->
      <div class="report-grid">
        <div class="card">
          <h2 class="card-title">Per Karyawan</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="drawer.by_employee.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="e in drawer.by_employee" :key="e.user_id">
                <td>{{ e.user_name }}<div class="caption">{{ e.shift_count }} shift · {{ e.transaction_count }} trx · selisih {{ signed(e.cash_difference) }}</div></td>
                <td class="num">{{ rupiah(e.total_sales) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Per Metode Bayar</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="report.by_method.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="m in report.by_method" :key="m.method">
                <td>{{ m.label }} <span class="caption">({{ m.count }}×)</span></td>
                <td class="num">{{ rupiah(m.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Dine In vs Take Away</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="report.by_delivery_type.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="d in report.by_delivery_type" :key="d.type">
                <td>{{ d.label }} <span class="caption">({{ d.count }}×)</span></td>
                <td class="num">{{ rupiah(d.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Per Kategori Menu</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="report.by_category.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="c in report.by_category" :key="c.category">
                <td>{{ c.label }} <span class="caption">({{ c.qty }} item)</span></td>
                <td class="num">{{ rupiah(c.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Per Jam</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="report.by_hour.length === 0"><td class="empty">Belum ada data.</td></tr>
              <tr v-for="h in report.by_hour" :key="h.hour">
                <td>{{ h.label }} <span class="caption">({{ h.count }}×)</span></td>
                <td class="num">{{ rupiah(h.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Menu Terlaris</h2>
          <table class="table compact">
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

      <div class="two-col">
        <div class="card">
          <h2 class="card-title">Kas Masuk / Keluar</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="drawer.cash_movements.length === 0"><td class="empty">Tidak ada kas masuk/keluar.</td></tr>
              <tr v-for="(m, i) in drawer.cash_movements" :key="i">
                <td>{{ m.reason }}<div class="caption">{{ dateTime(m.created_at) }} · Shift #{{ m.shift_id }} · {{ m.user_name }}</div></td>
                <td class="num" :class="{ minus: m.type === 'out' }">{{ m.type === 'out' ? '−' : '+' }}{{ rupiah(m.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="card">
          <h2 class="card-title">Pembatalan</h2>
          <table class="table compact">
            <tbody>
              <tr v-if="report.cancellations.length === 0"><td class="empty">Tidak ada pesanan dibatalkan.</td></tr>
              <tr v-for="c in report.cancellations" :key="c.order_number">
                <td>
                  <span class="font-mono">{{ c.order_number }}</span> · {{ c.place }}
                  <div class="caption">{{ dateTime(c.cancelled_at) }} · oleh {{ c.cancelled_by || '-' }} · {{ c.reason || 'tanpa alasan' }}</div>
                </td>
                <td class="num">{{ rupiah(c.total) }}</td>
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
const drawer = computed(() => report.value?.cash_drawer || { totals: {}, shifts: [], outside_shift: {}, cash_movements: [], by_employee: [] });
const owner = computed(() => report.value?.owner_profit || {});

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

function signed(v) {
  const n = Number(v || 0);
  return `${n > 0 ? '+' : ''}${rupiah(n)}`;
}

function time(iso) {
  return iso ? new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '';
}

function dateTime(iso) {
  return iso ? new Date(iso).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '-';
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

.caption {
  font-size: 12px;
  color: #71717a;
}

.two-col {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
  gap: var(--spacing-lg);
  margin-top: var(--spacing-lg);
}

.report-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: var(--spacing-lg);
  margin-top: var(--spacing-lg);
}

.table.compact {
  /* .table global punya min-width 660px; kartu rincian lebih sempit. */
  min-width: 0;
}

.table.compact td {
  padding: 8px 10px;
}

.total-row td {
  font-weight: 600;
  background: var(--color-surface-soft);
}

.num {
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.minus {
  color: var(--color-semantic-danger);
}

.small {
  font-size: 12px;
}

td.empty {
  text-align: center;
  color: #71717a;
  padding: 20px;
}

tfoot td {
  background: var(--color-surface-soft);
  font-weight: 600;
}

.reason-row td {
  font-size: 12px;
  color: #b91c1c;
  padding-top: 0;
  border-top: none;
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
