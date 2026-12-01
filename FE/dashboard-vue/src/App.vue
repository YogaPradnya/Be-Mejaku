<template>
  <!-- Halaman publik / mandiri: tanpa sidebar/topbar (Login, Customer) -->
  <div v-if="route.meta.public" class="public-shell" :class="{ 'customer-shell': route.name === 'customer-order' }">
    <RouterView />
    <AlertPopup />
  </div>
  <div v-else class="app-container">
    <div class="sidebar-backdrop" :class="{ active: session.sidebarOpen }" @click="session.sidebarOpen = false"></div>

    <Sidebar />

    <div class="main-wrapper" :class="{ expanded: session.sidebarCollapsed }">
      <Topbar :title="route.meta.title || 'Ringkasan'" />
      <main class="content-area">
        <RouterView @receipt="receiptOrder = $event" />
      </main>
    </div>

    <ReceiptModal :order="receiptOrder" @close="receiptOrder = null" />
    <ShiftModal />
    <AlertPopup />
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import Sidebar from './components/Sidebar.vue';
import Topbar from './components/Topbar.vue';
import ReceiptModal from './components/ReceiptModal.vue';
import ShiftModal from './components/ShiftModal.vue';
import AlertPopup from './components/AlertPopup.vue';
import { session, checkSession, fetchShift } from './store/session.js';

const route = useRoute();
const receiptOrder = ref(null);

const askOpenShift = () => {
  session.shiftModal = 'open';
};

let shiftTimer = null;

onMounted(() => {
  checkSession();
  window.addEventListener('mejaku:need-shift', askOpenShift);
  // Penjualan shift ikut bertambah dari pembayaran online pelanggan.
  shiftTimer = setInterval(() => {
    if (session.loggedIn) fetchShift();
  }, 30000);
});

onBeforeUnmount(() => {
  window.removeEventListener('mejaku:need-shift', askOpenShift);
  clearInterval(shiftTimer);
});
</script>

<style>
.public-shell {
  width: 100%;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background-color: var(--color-surface-soft, #fafafa);
}

.public-shell.customer-shell {
  display: block;
}
</style>
