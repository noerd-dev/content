import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/content-editor.js'],
            publicDirectory: 'dist',
            buildDirectory: 'build',
            hotFile: '../../public/vendor/content/hot',
            refresh: ['resources/views/**'],
        }),
    ],
});
