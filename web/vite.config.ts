import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';

// En desarrollo (npm run dev) /api se envía al contenedor web (que a su vez llega a la API) o a VITE_API_PROXY.
export default defineConfig({
  plugins: [react()],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  server: {
    port: 5173,
    proxy: { '/api': { target: process.env.VITE_API_PROXY ?? 'http://localhost:8088', changeOrigin: false } },
  },
  build: {
    sourcemap: false,
    chunkSizeWarningLimit: 900,
    rollupOptions: {
      output: {
        manualChunks: { mantine: ['@mantine/core', '@mantine/hooks', '@mantine/notifications', '@mantine/modals'], react: ['react', 'react-dom', 'react-router-dom'] },
      },
    },
  },
});
