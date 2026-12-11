import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwind from '@tailwindcss/vite';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

export default defineConfig(({ mode }) => {
    const guru = mode === 'guru';
    const dir = name => fileURLToPath(new URL(name, import.meta.url));
    return {
        define: guru ? {} : {
            __PREVIEW__: JSON.stringify(JSON.parse(readFileSync(dir('./database/data/materi.json'),'utf8')).map(row=>({
                ...row,soal:{pertanyaan:row.soal.pertanyaan,pilihan:row.soal.pilihan},
            }))),
        },
        root: dir(guru ? './frontend/guru' : './frontend/murid'),
        base: guru ? '/build-guru/' : './',
        plugins: [vue(), tailwind()],
        build: {
            outDir: dir(guru ? './public/build-guru' : './dist-android'),
            emptyOutDir: true,
            manifest: guru,
        },
    };
});
