/// <reference types="vitest/config" />
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// API Laravel (php artisan serve ou nginx) vers laquelle Vite relaie /api et /sanctum. Les E2E pointent ailleurs (VITE_API_TARGET).
// 127.0.0.1 et non localhost : sous Windows, localhost essaie d'abord IPv6 et perd 0,2 à 0,3 s par appel
const API_TARGET = process.env.VITE_API_TARGET ?? 'http://127.0.0.1:8000'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    port: 5173,
    proxy: {
      '/api': API_TARGET,
      '/sanctum': API_TARGET,
    },
  },
  test: {
    globals: true,
    environment: 'jsdom',
    setupFiles: ['./src/tests/setup.ts'],
    // Les parcours E2E (e2e/) sont lancés par Playwright, pas par Vitest
    include: ['src/**/*.test.{ts,tsx}'],
    css: false,
  },
})
