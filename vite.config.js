import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/auth.css',
                'resources/js/auth.js',
                'resources/js/pdf-viewer.jsx',
                'resources/js/seminar-annotator.jsx',
                'resources/js/student-workspace.jsx',
                'resources/js/review-workspace.jsx',
                'resources/js/review-batch.js',
                'resources/css/landing.css',
                'resources/js/landing.js',
                'resources/js/landing-header.js',
                'resources/js/finalization-review.js',
            ],
            refresh: true,
        }),
        react(),
    ],
});
