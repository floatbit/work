import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
export default defineConfig({ plugins: [vue()], build: { manifest: true, outDir: 'dist', rollupOptions: { input: 'src/main.js' } }, server: { proxy: { '/api': 'http://work.localhost' } } })
