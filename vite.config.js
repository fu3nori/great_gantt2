import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => ({
    // ビルド成果物内の参照（アイコンフォント等）は相対パスにし、本番の /great-gantt/ 配下でも
    // XAMPP の /great_gantt/public/ 配下でも同じビルドで動くようにする。開発サーバーはルートで動かす。
    base: mode === 'production' ? './' : '/',
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
}));
