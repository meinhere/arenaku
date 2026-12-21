import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss()],
  build: {
    rolldownOptions: {
      output: {
        // Vendor dan gambar hero menjadi chunk terpisah: terunduh paralel,
        // ter-cache antar deploy, dan chunk aplikasi tetap kecil.
        codeSplitting: {
          groups: [
            { name: 'vendor-react', test: /node_modules[\\/](react|react-dom|scheduler)[\\/]/ },
            { name: 'vendor-query', test: /node_modules[\\/]@tanstack[\\/]/ },
            { name: 'hero-image', test: /src[\\/]assets[\\/]hero\.ts/ },
          ],
        },
      },
    },
  },
  // Proxy /api ke backend lokal: browser melihat satu origin sehingga
  // cookie httpOnly SameSite=Lax bekerja persis seperti rewrite Vercel
  // di produksi (lihat vercel.json dan docs/DEPLOY-RENDER.md).
  server: {
    port: 5173,
    proxy: { '/api': 'http://localhost:8000' },
  },
  preview: {
    port: 4173,
    proxy: { '/api': 'http://localhost:8000' },
  },
})
