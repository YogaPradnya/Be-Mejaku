<template>
  <section class="page-view active">
    <div class="section-header align-inline">
      <h1 class="section-title">Gaji Operasional Toko</h1>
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
        Gaji bersih = gaji pokok + biaya lembur + bonus − potongan. Asuransi/BPJS dihitung terpisah.
        Pada tampilan harian, gaji pokok dan asuransi dibagi jumlah hari dalam bulan.
      </div>
      <button class="btn btn-secondary btn-sm" :disabled="loading" @click="load">Muat Ulang</button>
      <button class="btn btn-primary btn-sm" :disabled="exporting || !payroll" @click="exportSlips">
        {{ exporting === 'slips' ? 'Menyiapkan...' : 'Export Slip Gaji' }}
      </button>
    </div>

    <div v-if="loading && !payroll" class="card caption" style="margin-top: var(--spacing-lg);">Memuat gaji…</div>

    <template v-else-if="payroll">
      <div v-if="owner" class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Keuntungan Bersih Owner</h2>
        <p class="caption">Total diterima dikurangi gaji bersih karyawan, asuransi, dan biaya operasional.</p>
        <table class="table compact">
          <tbody>
            <tr><td>Total diterima</td><td class="num">{{ rupiah(owner.total_sales) }}</td></tr>
            <tr><td>− Gaji bersih karyawan</td><td class="num">{{ rupiah(owner.net_salary) }}</td></tr>
            <tr><td>− Asuransi / BPJS</td><td class="num">{{ rupiah(owner.insurance) }}</td></tr>
            <tr><td>− Biaya operasional</td><td class="num">{{ rupiah(owner.operational_cost) }}</td></tr>
            <tr><td><strong>Keuntungan bersih</strong></td><td class="num"><strong>{{ rupiah(owner.net_profit) }}</strong></td></tr>
            <tr><td>Risiko potongan gaji</td><td class="num">{{ rupiah(owner.deduction_risk) }}</td></tr>
          </tbody>
        </table>
      </div>

      <div class="metrics-grid" style="margin-top: var(--spacing-lg);">
        <div class="color-block-lime metric-panel">
          <div class="metric-header"><span class="metric-label">Gaji Pokok</span></div>
          <div class="metric-value">{{ rupiah(payroll.base_salary) }}</div>
        </div>
        <div class="color-block-lilac metric-panel">
          <div class="metric-header"><span class="metric-label">Asuransi</span></div>
          <div class="metric-value">{{ rupiah(payroll.insurance) }}</div>
        </div>
        <div class="color-block-mint metric-panel">
          <div class="metric-header"><span class="metric-label">Biaya Lembur</span></div>
          <div class="metric-value">{{ rupiah(payroll.overtime_pay) }}</div>
        </div>
        <div class="color-block-coral metric-panel">
          <div class="metric-header"><span class="metric-label">Gaji Bersih</span></div>
          <div class="metric-value">{{ rupiah(payroll.net_salary) }}</div>
          <div class="metric-footer"><span>Risiko potongan {{ rupiah(payroll.deduction_risk) }}</span></div>
        </div>
      </div>

      <div class="card" style="margin-top: var(--spacing-lg);">
        <h2 class="card-title">Rincian per Karyawan</h2>
        <div class="table-wrapper">
          <table class="table payroll-table">
            <thead>
              <tr>
                <th>Karyawan</th>
                <th class="num">Gaji Pokok</th>
                <th class="num">Asuransi</th>
                <th class="num">Lembur</th>
                <th class="num">Bonus</th>
                <th class="num">Potongan</th>
                <th class="num">Gaji Bersih</th>
                <th class="num">Risiko Potongan</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="payroll.employees.length === 0">
                <td colspan="9" class="empty">Belum ada akun karyawan.</td>
              </tr>
              <tr v-for="row in payroll.employees" :key="row.user_id">
                <td class="payroll-name">
                  <strong>{{ row.user_name }}</strong>
                  <div class="caption">Pokok bulanan {{ rupiah(row.monthly_base_salary) }}</div>
                </td>
                <td class="num">{{ rupiah(row.base_salary) }}</td>
                <td class="num">{{ rupiah(row.insurance) }}</td>
                <td class="num">{{ rupiah(row.overtime_pay) }}</td>
                <td class="num">{{ rupiah(row.bonus) }}</td>
                <td class="num">{{ rupiah(row.deduction) }}</td>
                <td class="num">{{ rupiah(row.net_salary) }}</td>
                <td class="num">{{ rupiah(row.deduction_risk) }}</td>
                <td class="col-action">
                  <button class="btn btn-secondary btn-sm" @click="openProfile(row)">Atur Gaji</button>
                  <button v-if="tab === 'daily'" class="btn btn-secondary btn-sm" @click="openRecord(row)">Catat Hari Ini</button>
                  <button class="btn btn-secondary btn-sm" :disabled="!!exporting" @click="exportSlip(row)">Slip</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card" style="margin-top: var(--spacing-lg);">
        <div class="section-header align-inline">
          <h2 class="card-title">Biaya Operasional</h2>
          <div class="expense-actions">
            <button class="btn btn-secondary btn-sm" :disabled="exporting || !payroll" @click="exportExpenses">
              {{ exporting === 'expenses' ? 'Menyiapkan...' : 'Export Excel' }}
            </button>
            <button class="btn btn-primary btn-sm" @click="showExpense = true">+ Catat Biaya</button>
          </div>
        </div>
        <p class="caption">Bahan baku, utilitas, kemasan, dan kebersihan ikut mengurangi keuntungan owner. Kas keluar shift: {{ rupiah(payroll.cash_out) }}.</p>
        <div v-if="expenseGroups.length" class="expense-summary">
          <div v-for="group in expenseGroups" :key="group.category" class="expense-chip">
            <span>{{ group.label }}</span>
            <strong>{{ rupiah(group.amount) }}</strong>
          </div>
          <div class="expense-chip expense-chip-total">
            <span>Total biaya tercatat</span>
            <strong>{{ rupiah(payroll.expense_total) }}</strong>
          </div>
        </div>
        <table class="table compact">
          <tbody>
            <tr v-if="payroll.expenses.length === 0"><td class="empty">Belum ada biaya operasional tercatat.</td></tr>
            <tr v-for="item in payroll.expenses" :key="item.id">
              <td>
                {{ item.title }}
                <div class="caption">{{ item.category_label || 'Lainnya' }} · {{ item.date }} · {{ item.note || 'tanpa catatan' }} · {{ item.user_name }}</div>
              </td>
              <td class="num">{{ rupiah(item.amount) }}</td>
              <td class="col-action"><button class="btn btn-secondary btn-sm" @click="removeExpense(item)">Hapus</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <div v-if="showProfile" class="modal-backdrop active" @click.self="showProfile = false">
      <div class="modal-card">
        <div class="modal-header">
          <h3 class="modal-title">Atur Gaji {{ profileForm.user_name }}</h3>
          <button class="modal-close-btn" @click="showProfile = false">&times;</button>
        </div>
        <form @submit.prevent="saveProfile">
          <div class="form-group"><label class="form-label">Gaji pokok bulanan</label><input v-model.number="profileForm.base_salary" type="number" min="0" class="form-input" required></div>
          <div class="form-group"><label class="form-label">Asuransi / BPJS bulanan</label><input v-model.number="profileForm.insurance_amount" type="number" min="0" class="form-input" required></div>
          <div class="form-group"><label class="form-label">Tarif lembur per jam</label><input v-model.number="profileForm.overtime_rate" type="number" min="0" class="form-input" required></div>
          <div class="form-group"><label class="form-label">Risiko potongan gaji bulanan</label><input v-model.number="profileForm.deduction_risk" type="number" min="0" class="form-input" required></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" @click="showProfile = false">Batal</button>
            <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">Simpan</button>
          </div>
        </form>
      </div>
    </div>

    <div v-if="showRecord" class="modal-backdrop active" @click.self="showRecord = false">
      <div class="modal-card">
        <div class="modal-header">
          <h3 class="modal-title">Catatan {{ date }} · {{ recordForm.user_name }}</h3>
          <button class="modal-close-btn" @click="showRecord = false">&times;</button>
        </div>
        <form @submit.prevent="saveRecord">
          <div class="form-group"><label class="form-label">Jam lembur</label><input v-model.number="recordForm.overtime_hours" type="number" min="0" max="24" step="0.5" class="form-input"></div>
          <div class="form-group"><label class="form-label">Biaya lembur</label><input v-model.number="recordForm.overtime_pay" type="number" min="0" class="form-input"><div class="caption">Kosongkan agar dihitung dari jam × tarif.</div></div>
          <div class="form-group"><label class="form-label">Bonus</label><input v-model.number="recordForm.bonus" type="number" min="0" class="form-input"></div>
          <div class="form-group"><label class="form-label">Potongan</label><input v-model.number="recordForm.deduction" type="number" min="0" class="form-input"></div>
          <div class="form-group"><label class="form-label">Risiko potongan hari ini</label><input v-model.number="recordForm.deduction_risk" type="number" min="0" class="form-input"></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" @click="showRecord = false">Batal</button>
            <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">Simpan</button>
          </div>
        </form>
      </div>
    </div>

    <div v-if="showExpense" class="modal-backdrop active" @click.self="showExpense = false">
      <div class="modal-card">
        <div class="modal-header">
          <h3 class="modal-title">Catat Biaya Operasional</h3>
          <button class="modal-close-btn" @click="showExpense = false">&times;</button>
        </div>
        <form @submit.prevent="saveExpense">
          <div class="form-group"><label class="form-label">Tanggal</label><input v-model="expenseForm.date" type="date" class="form-input" required></div>
          <div class="form-group">
            <label class="form-label">Kategori</label>
            <select v-model="expenseForm.category" class="form-select" required>
              <option v-for="c in expenseCategories" :key="c.value" :value="c.value">{{ c.label }}</option>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Nama biaya</label><input v-model="expenseForm.title" type="text" class="form-input" required maxlength="120" placeholder="Bahan baku dapur"></div>
          <div class="form-group"><label class="form-label">Jumlah</label><input v-model.number="expenseForm.amount" type="number" min="1" class="form-input" required></div>
          <div class="form-group"><label class="form-label">Catatan</label><input v-model="expenseForm.note" type="text" class="form-input" maxlength="200"></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" @click="showExpense = false">Batal</button>
            <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">Simpan</button>
          </div>
        </form>
      </div>
    </div>
  </section>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { session } from '../store/session.js';
import { api } from '../api/client.js';
import { rupiah } from '../utils/format.js';
import { notify, notifySuccess } from '../store/alert.js';
import { confirmDialog } from '../store/confirm.js';

function localDate(d = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

const today = localDate();
const tab = ref('daily');
const date = ref(today);
const month = ref(today.slice(0, 7));
const payroll = ref(null);
const owner = ref(null);
const loading = ref(false);
const busy = ref(false);
const exporting = ref('');
const showProfile = ref(false);
const showRecord = ref(false);
const showExpense = ref(false);
const profileForm = reactive({ user_id: null, user_name: '', base_salary: 0, insurance_amount: 0, overtime_rate: 0, deduction_risk: 0 });
const recordForm = reactive({ user_id: null, user_name: '', overtime_hours: 0, overtime_pay: null, bonus: 0, deduction: 0, deduction_risk: 0 });
const expenseCategories = [
  { value: 'bahan', label: 'Bahan baku' },
  { value: 'utilitas', label: 'Utilitas (listrik, air, gas, internet)' },
  { value: 'kemasan', label: 'Kemasan' },
  { value: 'kebersihan', label: 'Kebersihan' },
  { value: 'lainnya', label: 'Lainnya' }
];
const expenseForm = reactive({ date: today, category: 'bahan', title: '', amount: 0, note: '' });
const expenseGroups = computed(() => {
  const totals = {};
  for (const item of payroll.value?.expenses || []) {
    const key = item.category || 'lainnya';
    if (!totals[key]) totals[key] = { category: key, label: item.category_label || 'Lainnya', amount: 0 };
    totals[key].amount += Number(item.amount || 0);
  }
  return expenseCategories
    .map((c) => totals[c.value])
    .filter(Boolean);
});

function periodParams() {
  return tab.value === 'daily' ? { date: date.value } : { month: month.value };
}

function periodStamp() {
  return tab.value === 'daily' ? date.value : month.value;
}

async function exportSlips() {
  exporting.value = 'slips';
  try {
    await api.exportPayroll(periodParams(), `slip-gaji-${periodStamp()}.csv`);
  } catch (e) {
    notify('Gagal export slip gaji: ' + e.message);
  } finally {
    exporting.value = '';
  }
}

async function exportSlip(row) {
  exporting.value = 'slip';
  try {
    const slug = String(row.user_name || 'karyawan').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    await api.exportPayrollSlip(row.user_id, periodParams(), `slip-gaji-${slug}-${periodStamp()}.csv`);
  } catch (e) {
    notify('Gagal export slip gaji: ' + e.message);
  } finally {
    exporting.value = '';
  }
}

async function exportExpenses() {
  exporting.value = 'expenses';
  try {
    await api.exportOperationalExpenses(periodParams(), `biaya-operasional-${periodStamp()}.csv`);
  } catch (e) {
    notify('Gagal export biaya operasional: ' + e.message);
  } finally {
    exporting.value = '';
  }
}

async function load() {
  if (!session.loggedIn) return;
  loading.value = true;
  try {
    const res = tab.value === 'daily'
      ? await api.payroll({ date: date.value })
      : await api.payroll({ month: month.value });
    payroll.value = res.data;
    try {
      const report = tab.value === 'daily'
        ? await api.dailyReport(date.value)
        : await api.monthlyReport(month.value);
      owner.value = report.data?.owner_profit || null;
    } catch (e) {
      owner.value = null;
    }
  } catch (e) {
    notify('Gagal memuat gaji: ' + e.message);
  } finally {
    loading.value = false;
  }
}

watch([tab, date, month, () => session.loggedIn], () => {
  payroll.value = null;
  owner.value = null;
  load();
}, { immediate: true });

function openProfile(row) {
  Object.assign(profileForm, {
    user_id: row.user_id,
    user_name: row.user_name,
    base_salary: row.monthly_base_salary,
    insurance_amount: row.monthly_insurance,
    overtime_rate: row.overtime_rate,
    deduction_risk: row.monthly_deduction_risk
  });
  showProfile.value = true;
}

function openRecord(row) {
  Object.assign(recordForm, {
    user_id: row.user_id,
    user_name: row.user_name,
    overtime_hours: row.overtime_hours || 0,
    overtime_pay: row.overtime_pay || null,
    bonus: row.bonus || 0,
    deduction: row.deduction || 0,
    deduction_risk: row.deduction_risk || 0
  });
  showRecord.value = true;
}

async function saveProfile() {
  busy.value = true;
  try {
    await api.saveSalaryProfile(profileForm.user_id, {
      base_salary: Number(profileForm.base_salary || 0),
      insurance_amount: Number(profileForm.insurance_amount || 0),
      overtime_rate: Number(profileForm.overtime_rate || 0),
      deduction_risk: Number(profileForm.deduction_risk || 0)
    });
    showProfile.value = false;
    notifySuccess('Profil gaji disimpan.');
    await load();
  } catch (e) {
    notify(e.data?.message || e.message);
  } finally {
    busy.value = false;
  }
}

async function saveRecord() {
  busy.value = true;
  const body = {
    user_id: recordForm.user_id,
    date: date.value,
    overtime_hours: Number(recordForm.overtime_hours || 0),
    bonus: Number(recordForm.bonus || 0),
    deduction: Number(recordForm.deduction || 0),
    deduction_risk: Number(recordForm.deduction_risk || 0)
  };
  if (recordForm.overtime_pay !== null && recordForm.overtime_pay !== '') {
    body.overtime_pay = Number(recordForm.overtime_pay);
  }
  try {
    await api.savePayrollRecord(body);
    showRecord.value = false;
    notifySuccess('Catatan gaji harian disimpan.');
    await load();
  } catch (e) {
    notify(e.data?.message || e.message);
  } finally {
    busy.value = false;
  }
}

async function saveExpense() {
  busy.value = true;
  try {
    await api.createOperationalExpense({
      date: expenseForm.date,
      category: expenseForm.category,
      title: expenseForm.title.trim(),
      amount: Number(expenseForm.amount || 0),
      note: expenseForm.note.trim() || null
    });
    showExpense.value = false;
    expenseForm.category = 'bahan';
    expenseForm.title = '';
    expenseForm.amount = 0;
    expenseForm.note = '';
    notifySuccess('Biaya operasional dicatat.');
    await load();
  } catch (e) {
    notify(e.data?.message || e.message);
  } finally {
    busy.value = false;
  }
}

async function removeExpense(item) {
  const ok = await confirmDialog({
    title: `Hapus biaya ${item.title}?`,
    message: 'Biaya ini tidak lagi mengurangi keuntungan owner.',
    confirmText: 'Ya, Hapus',
    danger: true
  });
  if (!ok) return;
  try {
    await api.deleteOperationalExpense(item.id);
    notifySuccess('Biaya operasional dihapus.');
    await load();
  } catch (e) {
    notify(e.data?.message || e.message);
  }
}
</script>

<style scoped>
.payroll-table {
  min-width: 1100px;
}
.expense-actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.payroll-name {
  min-width: 180px;
  white-space: nowrap;
}
.caption {
  font-size: 12px;
  color: #71717a;
}
.table.compact {
  min-width: 0;
}
.table.compact td {
  padding: 8px 10px;
}
.num {
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}
.expense-summary {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 12px 0 16px;
}
.expense-chip {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 140px;
  padding: 10px 12px;
  border: 1px solid #ececec;
  border-radius: 10px;
  background: #fafafa;
  font-size: 12px;
  color: #71717a;
}
.expense-chip strong {
  color: #111;
  font-size: 14px;
}
.expense-chip-total {
  background: #111;
  border-color: #111;
  color: #d4d4d8;
}
.expense-chip-total strong {
  color: #fff;
}
</style>
