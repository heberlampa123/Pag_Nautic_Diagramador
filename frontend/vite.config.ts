import path from 'node:path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// Las peticiones a /api y /sanctum se reenvían al backend de Laravel (Sail, puerto 80),
// así la SPA y la API comparten dominio y la sesión de Sanctum funciona sin CORS.
export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': path.resolve(import.meta.dirname, './src') },
  },
  server: {
    proxy: {
      '/api': 'http://localhost',
      '/sanctum': 'http://localhost',
    },
  },
})
