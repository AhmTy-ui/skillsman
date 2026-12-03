import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// In local development the SPA is served from localhost:5173 and proxies API calls
// to Laravel so that Sanctum session cookies stay first-party (same top-level domain).
export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    port: 5173,
    proxy: {
      // 127.0.0.1 rather than localhost: Node may resolve localhost to ::1 while artisan serve listens on IPv4.
      '/api': { target: 'http://127.0.0.1:8000', changeOrigin: false },
      '/sanctum': { target: 'http://127.0.0.1:8000', changeOrigin: false },
    },
  },
});
