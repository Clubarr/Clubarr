import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [laravel({ input: ['resources/js/clubarr.js', 'resources/theme/seasonal-entry.js'], refresh: true }), vue()],
});
