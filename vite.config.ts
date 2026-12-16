import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import { devtools } from '@tanstack/devtools-vite';
import tailwindcss from '@tailwindcss/vite';
import babel from '@rolldown/plugin-babel';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import inertia from '@inertiajs/vite';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        devtools(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app/app.tsx',
                'resources/css/blatui-livewire.css',
                'resources/js/blatui/livewire.ts',
                'resources/css/filament/admin/theme.css',
                'resources/css/reports.css',
                'resources/js/reports/charts.ts',
            ],
            refresh: true,
        }),
        inertia(),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            path: 'resources/js/shared/wayfinder',
            formVariants: true,
        }),
    ],
});
