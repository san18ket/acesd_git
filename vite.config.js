import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

export default defineConfig({
  plugins: [tailwindcss()],
  // Relative base ensures compiled CSS font/image URLs work in domain-root,
  // subdirectory, renamed-folder, and space-in-folder deployments.
  base: './',
  publicDir: false,
  server: {
    host: '127.0.0.1',
    port: 5173,
    strictPort: true,
    cors: true,
  },
  build: {
    outDir: 'assets/dist',
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
    cssCodeSplit: true,
    assetsInlineLimit: 0,
    rollupOptions: {
      input: {
        publicCss: path.resolve(__dirname, 'assets/src/css/public.css'),
        publicJs: path.resolve(__dirname, 'assets/src/js/public.js'),
        frontendCss: path.resolve(__dirname, 'assets/src/css/frontend.css'),
        authCss: path.resolve(__dirname, 'assets/src/css/auth.css'),
        authJs: path.resolve(__dirname, 'assets/src/js/auth.js'),
        adminCss: path.resolve(__dirname, 'assets/src/css/admin.css'),
        adminJs: path.resolve(__dirname, 'assets/src/js/admin.js'),
      },
    },
  },
});
