/**
 * Modal konfirmasi global (pengganti window.confirm / window.prompt).
 *
 *   if (!(await confirmDialog({ title, message, confirmText, danger: true }))) return;
 *   const reason = await confirmDialog({ title, message, input: { label, required: true } });
 *
 * Mengembalikan true/false, atau teks isian (null bila dibatalkan) bila `input` diisi.
 */
import { reactive } from 'vue';

export const confirmState = reactive({
  open: false,
  title: '',
  message: '',
  details: [],
  confirmText: 'Ya, Lanjutkan',
  cancelText: 'Batal',
  danger: false,
  input: null,
  value: '',
  resolve: null
});

export function confirmDialog(options = {}) {
  // Dialog sebelumnya yang masih terbuka dianggap dibatalkan.
  if (confirmState.resolve) settle(false);

  return new Promise((resolve) => {
    Object.assign(confirmState, {
      open: true,
      title: options.title || 'Konfirmasi',
      message: options.message || '',
      details: options.details || [],
      confirmText: options.confirmText || 'Ya, Lanjutkan',
      cancelText: options.cancelText || 'Batal',
      danger: !!options.danger,
      input: options.input || null,
      value: options.input?.value || '',
      resolve
    });
  });
}

export function settle(confirmed) {
  const { resolve, input, value } = confirmState;
  confirmState.open = false;
  confirmState.resolve = null;
  if (!resolve) return;
  if (input) resolve(confirmed ? value.trim() : null);
  else resolve(!!confirmed);
}
