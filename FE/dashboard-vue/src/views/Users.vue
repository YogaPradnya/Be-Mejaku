<template>
  <section class="page-view active">
    <div class="section-header align-inline">
      <h1 class="section-title">Kelola Karyawan</h1>
      <button class="btn btn-primary btn-sm" :disabled="!canManage" @click="openAdd">+ Tambah Akun</button>
    </div>

    <div class="card">
      <div class="table-toolbar">
        <div class="font-caption" style="color: #71717a;">
          Setiap karyawan memakai akun sendiri agar penjualan per shift bisa dipertanggungjawabkan.
        </div>
        <div class="topbar-search table-search-input">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8" /><line x1="21" y1="21" x2="16.65" y2="16.65" /></svg>
          <input v-model="search" type="text" placeholder="Cari nama / email...">
        </div>
      </div>

      <div class="table-wrapper">
        <table class="table">
          <thead>
            <tr>
              <th>Nama</th>
              <th>Email</th>
              <th>Role</th>
              <th>Status</th>
              <th style="text-align: right;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="rows.length === 0">
              <td colspan="5" style="text-align: center; padding: 28px; color: #71717a;">Tidak ada akun yang cocok.</td>
            </tr>
            <tr v-for="u in rows" :key="u.id">
              <td>
                <strong>{{ u.name }}</strong>
                <span v-if="u.id === session.user?.id" class="badge badge-neutral" style="margin-left: 6px;">Anda</span>
              </td>
              <td class="font-mono" style="font-size: 12px;">{{ u.email }}</td>
              <td>
                <span class="badge" :class="u.role === 'admin' ? 'badge-warning' : 'badge-neutral'">
                  {{ u.role === 'admin' ? 'Admin' : 'Karyawan' }}
                </span>
              </td>
              <td>
                <span class="badge" :class="u.is_active ? 'badge-success' : 'badge-danger'">
                  <span class="badge-dot"></span>{{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
              </td>
              <td class="col-action">
                <button class="btn btn-secondary btn-sm" @click="openEdit(u)">Ubah</button>
                <button
                  v-if="u.id !== session.user?.id"
                  class="btn btn-secondary btn-sm"
                  @click="toggleActive(u)"
                >{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                <button
                  v-if="u.id !== session.user?.id"
                  class="btn btn-secondary btn-sm"
                  style="color: var(--color-semantic-danger); border-color: rgba(220, 38, 38, 0.3);"
                  @click="remove(u)"
                >Hapus</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div v-if="showModal" class="modal-backdrop active" @click.self="showModal = false">
      <div class="modal-card">
        <div class="modal-header">
          <h3 class="modal-title">{{ editing ? 'Ubah Akun' : 'Tambah Akun' }}</h3>
          <button class="modal-close-btn" @click="showModal = false">&times;</button>
        </div>
        <form @submit.prevent="save">
          <div class="form-group">
            <label class="form-label">Nama</label>
            <input v-model="form.name" type="text" class="form-input" required maxlength="100" placeholder="Budi Santoso">
          </div>
          <div class="form-group">
            <label class="form-label">Email (untuk login)</label>
            <input v-model="form.email" type="email" class="form-input" required placeholder="budi@mejaku.local">
          </div>
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: var(--spacing-md);">
            <div class="form-group">
              <label class="form-label">{{ editing ? 'Password baru (opsional)' : 'Password' }}</label>
              <input
                v-model="form.password"
                type="password"
                class="form-input"
                :required="!editing"
                minlength="6"
                :placeholder="editing ? 'Kosongkan bila tetap' : 'Min. 6 karakter'"
                autocomplete="new-password"
              >
            </div>
            <div class="form-group">
              <label class="form-label">Role</label>
              <select v-model="form.role" class="form-select" :disabled="editing?.id === session.user?.id">
                <option value="karyawan">Karyawan / Kasir</option>
                <option value="admin">Admin</option>
              </select>
            </div>
          </div>
          <p class="font-caption" style="color: #71717a; margin: 0;">
            Karyawan tidak bisa mengakses Kelola Menu, Kelola Promo, dan Kelola Karyawan.
          </p>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" @click="showModal = false">Batal</button>
            <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ editing ? 'Simpan' : 'Tambah' }}</button>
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
import { notify, notifySuccess } from '../store/alert.js';
import { confirmDialog } from '../store/confirm.js';

const users = ref([]);
const search = ref('');
const showModal = ref(false);
const editing = ref(null);
const busy = ref(false);
const form = reactive({ name: '', email: '', password: '', role: 'karyawan' });

const canManage = computed(() => session.loggedIn && session.apiOnline);

const rows = computed(() => {
  const q = (search.value || session.globalSearch).trim().toLowerCase();
  return users.value
    .filter((u) => !q || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q))
    .sort((a, b) => (a.role === b.role ? a.name.localeCompare(b.name) : a.role === 'admin' ? -1 : 1));
});

async function fetchUsers() {
  if (!canManage.value) {
    users.value = [];
    return;
  }
  try {
    const res = await api.listUsers();
    users.value = res.data || [];
  } catch (e) {
    notify('Gagal memuat akun: ' + e.message);
  }
}

watch(() => session.apiOnline, fetchUsers, { immediate: true });

function openAdd() {
  editing.value = null;
  Object.assign(form, { name: '', email: '', password: '', role: 'karyawan' });
  showModal.value = true;
}

function openEdit(u) {
  editing.value = u;
  Object.assign(form, { name: u.name, email: u.email, password: '', role: u.role });
  showModal.value = true;
}

async function save() {
  busy.value = true;
  const body = { name: form.name.trim(), email: form.email.trim(), role: form.role };
  if (form.password) body.password = form.password;
  try {
    if (editing.value) {
      await api.updateUser(editing.value.id, body);
      notifySuccess(`Akun ${body.name} diperbarui.`);
    } else {
      await api.createUser(body);
      notifySuccess(`Akun ${body.name} dibuat.`);
    }
    showModal.value = false;
    await fetchUsers();
  } catch (e) {
    notify(e.data?.message || e.message || 'Gagal menyimpan akun.');
  } finally {
    busy.value = false;
  }
}

async function toggleActive(u) {
  const action = u.is_active ? 'Nonaktifkan' : 'Aktifkan';
  const ok = await confirmDialog({
    title: `${action} akun ${u.name}?`,
    message: u.is_active
      ? 'Akun tidak bisa login dan sesi yang sedang aktif langsung berakhir. Riwayat shift tetap tersimpan.'
      : 'Akun bisa login kembali.',
    confirmText: `Ya, ${action}`,
    danger: u.is_active
  });
  if (!ok) return;
  try {
    await api.updateUser(u.id, { is_active: !u.is_active });
    await fetchUsers();
    notifySuccess(`Akun ${u.name} ${u.is_active ? 'dinonaktifkan' : 'diaktifkan'}.`);
  } catch (e) {
    notify(e.data?.message || e.message);
  }
}

async function remove(u) {
  const ok = await confirmDialog({
    title: `Hapus akun ${u.name}?`,
    message: 'Akun dihapus permanen. Akun yang punya riwayat shift tidak bisa dihapus — nonaktifkan saja.',
    confirmText: 'Ya, Hapus',
    danger: true
  });
  if (!ok) return;
  try {
    await api.deleteUser(u.id);
    await fetchUsers();
    notifySuccess(`Akun ${u.name} dihapus.`);
  } catch (e) {
    notify(e.data?.message || e.message);
  }
}
</script>
