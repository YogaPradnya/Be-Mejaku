<template>
  <div v-if="confirmState.open" class="modal-backdrop active confirm-backdrop" @click.self="settle(false)">
    <div class="modal-card confirm-card" role="alertdialog" aria-modal="true" :aria-label="confirmState.title">
      <div class="confirm-icon" :class="confirmState.danger ? 'danger' : 'info'">
        <svg v-if="confirmState.danger" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" /><line x1="12" y1="9" x2="12" y2="13" /><line x1="12" y1="17" x2="12.01" y2="17" /></svg>
        <svg v-else width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10" /><line x1="12" y1="16" x2="12" y2="12" /><line x1="12" y1="8" x2="12.01" y2="8" /></svg>
      </div>
      <h3 class="confirm-title">{{ confirmState.title }}</h3>
      <p v-if="confirmState.message" class="confirm-message">{{ confirmState.message }}</p>

      <dl v-if="confirmState.details.length" class="confirm-details">
        <template v-for="(d, i) in confirmState.details" :key="i">
          <dt>{{ d.label }}</dt>
          <dd>{{ d.value }}</dd>
        </template>
      </dl>

      <form @submit.prevent="submit">
        <div v-if="confirmState.input" class="form-group" style="text-align: left;">
          <label class="form-label" for="confirm-input">{{ confirmState.input.label }}</label>
          <textarea
            id="confirm-input"
            ref="inputEl"
            v-model="confirmState.value"
            class="form-textarea"
            rows="2"
            maxlength="255"
            :placeholder="confirmState.input.placeholder || ''"
          ></textarea>
        </div>

        <div class="confirm-actions">
          <button type="button" class="btn btn-secondary" @click="settle(false)">{{ confirmState.cancelText }}</button>
          <button
            ref="confirmBtn"
            type="submit"
            class="btn"
            :class="confirmState.danger ? 'btn-danger' : 'btn-primary'"
            :disabled="inputMissing"
          >{{ confirmState.confirmText }}</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { confirmState, settle } from '../store/confirm.js';

const inputEl = ref(null);
const confirmBtn = ref(null);

const inputMissing = computed(() => !!confirmState.input?.required && !confirmState.value.trim());

function submit() {
  if (inputMissing.value) return;
  settle(true);
}

watch(() => confirmState.open, async (open) => {
  if (!open) return;
  await nextTick();
  (inputEl.value || confirmBtn.value)?.focus();
});

const onKey = (e) => {
  if (confirmState.open && e.key === 'Escape') settle(false);
};

onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<style scoped>
.confirm-backdrop {
  z-index: 2000;
}

.confirm-card {
  max-width: 420px;
  text-align: center;
  padding-top: 28px;
}

.confirm-icon {
  width: 48px;
  height: 48px;
  border-radius: 50%;
  margin: 0 auto 12px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.confirm-icon.danger {
  background: var(--color-block-pink);
  color: var(--color-semantic-danger, #dc2626);
}

.confirm-icon.info {
  background: var(--color-block-lilac);
  color: var(--color-ink, #09090b);
}

.confirm-title {
  font-size: 18px;
  font-weight: 600;
  margin: 0 0 6px;
}

.confirm-message {
  font-size: 14px;
  color: #52525b;
  line-height: 1.5;
  margin: 0 0 14px;
}

.confirm-details {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 6px 12px;
  text-align: left;
  background: var(--color-surface-soft);
  border-radius: var(--rounded-md, 8px);
  padding: 10px 14px;
  margin: 0 0 14px;
  font-size: 13px;
}

.confirm-details dt {
  color: #71717a;
}

.confirm-details dd {
  margin: 0;
  font-weight: 600;
  text-align: right;
}

.confirm-actions {
  display: flex;
  gap: 8px;
  justify-content: center;
  margin-top: 6px;
}

.confirm-actions .btn {
  min-width: 120px;
  justify-content: center;
}

.btn-danger {
  background: var(--color-semantic-danger, #dc2626);
  color: #fff;
  border: 1px solid transparent;
}

.btn-danger:hover {
  filter: brightness(0.95);
}

.confirm-actions .btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
  filter: none;
}
</style>
