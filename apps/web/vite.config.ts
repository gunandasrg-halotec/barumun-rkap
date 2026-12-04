// SRS-01
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vitest/config'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  // SRS-01: backend RKAP lokal; produksi merutekan /api lewat origin yang sama.
  server: { proxy: { '/api': 'http://127.0.0.1:8000' } },
  // Batas waktu dinaikkan: interaksi userEvent pada tabel lebar (SRS-37) melewati 5 detik
  // bawaan di mesin yang lambat, sehingga uji menjadi tidak stabil.
  test: { environment: 'jsdom', testTimeout: 20_000 },
})
