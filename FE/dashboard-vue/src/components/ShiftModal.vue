<template>
  <div v-if="mode" class="modal-backdrop active" @click.self="close">
    <div class="modal-card">
      <div class="modal-header">
        <h3 class="modal-title">{{ mode === 'open' ? 'Buka Shift' : (isForceClose ? 'Tutup Paksa Shift' : 'Tutup Shift') }}</h3>
        <button class="modal-close-btn" @click="close">&times;</button>
      </div>

      <!-- ===== BUKA SHIFT ===== -->
      <form v-if="mode === 'open'" @submit.prevent="openShift">
        <p v-if="session.shift" class="shift-warning">
          Masih ada shift aktif milik <strong>{{ session.shift.user.name }}</strong>. Shift itu harus ditutup dulu.
        </p>
        <p v-else class="font-caption" style="color: #71717a; margin-top: 0;">
          Penjualan mulai dihitung dari <strong>Rp 0</strong> atas nama <strong>{{ session.user?.name }}</strong>
          sampai shift ditutup.
        </p>
        <div class="form-group">
          <label class="form-label">Modal awal kas di laci (Rp)</label>
          <input v-model.number="openingCash" type="number" class="form-input" min="0" required :disabled="!!session.shift">
          <div class="quick-amounts">
            <button v-for="v in [0, 100000, 200000, 500000]" :key="v" type="button" class="btn btn-secondary btn-sm" :disabled="!!session.shift" @click="openingCash = v">{{ rupiah(v) }}</button>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Catatan (opsional)</label>
          <input v-model="note" type="text" class="form-input" maxlength="255" placeholder="mis. Shift pagi" :disabled="!!session.shift">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" @click="close">Batal</button>
          <button type="submit" class="btn btn-primary btn-sm" :disabled="busy || !!session.shift">Mulai Shift</button>
        </div>
      </form>

      <!-- ===== TUTUP SHIFT ===== -->
      <form v-else-if="shift" @submit.prevent="closeShift">
        <div class="shift-meta">
          <div><span class="font-caption">Karyawan</span><strong>{{ shift.user.name }}</strong></div>
          <div><span class="font-caption">Mulai</span><strong>{{ formatDateTime(shift.opened_at) }}</strong></div>
          <div><span class="font-caption">Transaksi</span><strong>{{ shift.transaction_count }}</strong></div>
        </div>

        <p v-if="!canClose" class="shift-warning">
          Shift ini milik {{ shift.user.name }}. Hanya pemilik shift atau admin yang bisa menutupnya.
        </p>

        <table class="table shift-table">
          <tbody>
            <tr v-for="m in shift.sales_by_method" :key="m.method">
              <td>{{ m.label }} <span class="font-caption">({{ m.count }}x)</span></td>
              <td class="num">{{ rupiah(m.amount) }}</td>
            </tr>
            <tr v-if="shift.sales_by_method.length === 0">
              <td colspan="2" style="color: #71717a;">Belum ada transaksi lunas di shift ini.</td>
            </tr>
            <tr class="total-row">
              <td>Total penjualan shift</td>
              <td class="num">{{ rupiah(shift.total_sales) }}</td>
            </tr>
            <tr>
              <td>Modal awal + penjualan tunai</td>
              <td class="num">{{ rupiah(shift.opening_cash) }} + {{ rupiah(shift.cash_sales) }}</td>
            </tr>
            <tr class="total-row">
              <td>Uang tunai seharusnya di laci</td>
              <td class="num">{{ rupiah(shift.expected_cash) }}</td>
            </tr>
          </tbody>
        </table>

        <div class="form-group">
          <label class="form-label">Uang fisik di laci saat ini (Rp)</label>
          <input v-model.number="closingCash" type="number" class="form-input" min="0" required :disabled="!canClose">
        </div>
        <p v-if="closingCash !== '' && closingCash !== null" class="cash-diff" :class="diffClass">
          Selisih kas: <strong>{{ diff > 0 ? '+' : '' }}{{ rupiah(diff) }}</strong>
          {{ diff === 0 ? '(pas)' : diff < 0 ? '(kurang)' : '(lebih)' }}
        </p>
        <div class="form-group">
          <label class="form-label">Catatan (opsional)</label>
          <input v-model="note" type="text" class="form-input" maxlength="255" placeholder="mis. alasan selisih kas" :disabled="!canClose">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" @click="close">Batal</button>
          <button type="submit" class="btn btn-primary btn-sm" :disabled="busy || !canClose">Tutup Shift</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { session, fetchShift, isAdmin } from '../store/session.js';
import { api } from '../api/client.js';
import { rupiah, formatDateTime } from '../utils/orders.js';
import { notify, notifySuccess } from '../store/alert.js';

const openingCash = ref(0);
const closingCash = ref('');
const note = ref('');
const busy = ref(false);

const mode = computed(() => session.shiftModal);
const shift = computed(() => session.shift);
const isForceClose = computed(() => shift.value && shift.value.user.id !== session.user?.id);
const canClose = computed(() => shift.value && (!isForceClose.value || isAdmin()));
const diff = computed(() => Number(closingCash.value || 0) - Number(shift.value?.expected_cash || 0));
const diffClass = computed(() => (diff.value === 0 ? 'ok' : diff.value < 0 ? 'minus' : 'plus'));

watch(mode, async (m) => {
  if (!m) return;
  note.value = '';
  openingCash.value = 0;
  closingCash.value = '';
  // Data penjualan terbaru sebelum ditampilkan.
  await fetchShift();
  if (m === 'close' && !session.shift) {
    notify('Tidak ada shift yang sedang aktif.');
    close();
  }
});

function close() {
  session.shiftModal = null;
}

async function openShift() {
  busy.value = true;
  try {
    const res = await api.openShift({ opening_cash: Number(openingCash.value) || 0, note: note.value || null });
    session.shift = res.data;
    notifySuccess(`Shift dimulai atas nama ${res.data.user.name}.`);
    close();
  } catch (e) {
    notify(e.data?.message || e.message);
    await fetchShift();
  } finally {
    busy.value = false;
  }
}

async function closeShift() {
  const label = diff.value === 0 ? 'pas' : `${diff.value > 0 ? 'lebih' : 'kurang'} ${rupiah(Math.abs(diff.value))}`;
  if (!window.confirm(`Tutup shift ${shift.value.user.name}? Penjualan ${rupiah(shift.value.total_sales)}, kas ${label}.`)) return;
  busy.value = true;
  try {
    const res = await api.closeShift({ closing_cash: Number(closingCash.value) || 0, note: note.value || null });
    session.shift = null;
    notifySuccess(`Shift ditutup. Total penjualan ${rupiah(res.data.total_sales)}.`);
    close();
  } catch (e) {
    notify(e.data?.message || e.message);
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.quick-amounts {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 8px;
}

.shift-warning {
  background: var(--color-block-pink);
  border-radius: var(--rounded-md, 8px);
  padding: 10px 12px;
  font-size: 13px;
  margin-top: 0;
}

.shift-meta {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  margin-bottom: 12px;
}

.shift-meta > div {
  display: flex;
  flex-direction: column;
  gap: 2px;
  background: var(--color-surface-soft);
  border-radius: var(--rounded-md, 8px);
  padding: 8px 10px;
  font-size: 13px;
}

.shift-table {
  /* .table global punya min-width 660px; modal hanya 540px. */
  min-width: 0;
  margin-bottom: 12px;
}

.shift-table td {
  padding: 8px 10px;
  font-size: 13px;
}

.shift-table .num {
  text-align: right;
  font-family: var(--font-mono, monospace);
  white-space: nowrap;
}

.shift-table .total-row td {
  font-weight: 600;
  background: var(--color-surface-soft);
}

.cash-diff {
  font-size: 13px;
  padding: 8px 12px;
  border-radius: var(--rounded-md, 8px);
  margin-top: 0;
}

.cash-diff.ok { background: var(--color-block-mint); }
.cash-diff.minus { background: var(--color-block-pink); }
.cash-diff.plus { background: var(--color-block-cream); }
</style>
