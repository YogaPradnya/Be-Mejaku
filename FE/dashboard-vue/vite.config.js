import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '');

  return {
    plugins: [vue()],
    // base relatif agar hasil build bisa dibuka dari file/preview statis
    base: './',
    server: {
      port: 5173,
      // Teruskan /api ke backend Laravel saat dev agar bebas CORS.
      // Backend jalan di 8001 (8000 dipakai app lain); ubah via VITE_BACKEND_TARGET.
      proxy: {
        '/api': {
          target: env.VITE_BACKEND_TARGET || 'http://127.0.0.1:8001',
          changeOrigin: true
        }
      }
    }
  };
});
