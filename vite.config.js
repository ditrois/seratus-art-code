import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { readFileSync } from 'node:fs';

export default defineConfig({
    // Keep third-party notices alongside both distributable bundles.
    build: { license: { fileName: 'assets/third-party-licenses.md' } },
    plugins: [
        {
            name: 'seratus-license-notices',
            apply: 'build',
            generateBundle() {
                const files = ['LICENSE', 'THIRD_PARTY_NOTICES.md', 'licenses/laravel-MIT.txt', 'licenses/heroicons-MIT.txt', 'licenses/headlessui-MIT.txt'];
                this.emitFile({ type: 'asset', fileName: 'assets/seratus-notices.txt',
                    source: files.map(file => `\n--- ${file} ---\n${readFileSync(new URL(file, import.meta.url), 'utf8')}`).join('\n') });
            },
        },
        laravel({
            input: 'resources/js/app.js',
            ssr: 'resources/js/ssr.js',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
});
