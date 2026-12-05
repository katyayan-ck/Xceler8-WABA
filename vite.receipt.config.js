// To-do 1.14: builds the static stylesheet of the receipt print page (resources/css/receipt-print.css →
// public/css/print/receipt-print.css). Run with `npm run build:receipt-css`; the output is committed.
import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [tailwindcss()],
    publicDir: false,
    build: {
        outDir: 'public/css/print',
        emptyOutDir: true,
        cssCodeSplit: true,
        rollupOptions: {
            input: { 'receipt-print': 'resources/css/receipt-print.css' },
            output: { assetFileNames: '[name][extname]' },
        },
    },
});
