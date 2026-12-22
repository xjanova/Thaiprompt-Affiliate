import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/theme-v4.css', // ธีมนวลทองคำ V4 (หลังบ้านธีมเดียว)
                'resources/css/admin-royal.css',
                'resources/css/admin-royal-skin.css', // หลังบ้านแนว C กรมท่า-ทอง (layouts/admin-royal)
                'resources/css/storefront-aurora.css', // กระจก + 3D หนา + ลาวาแลมป์ (โหลดเฉพาะหน้าร้าน)
                'resources/js/app.js',
                'resources/js/wealth-guide-pro.js',
                'resources/js/service-worker-register.js', // Service Worker
                'resources/js/echo-setup.js', // Laravel Echo
                'resources/js/echo.js', // Laravel Echo ของจอลูกค้า POS
                'resources/js/workflow-diagram.js', // n8n-style Workflow Diagram
                'resources/js/mlm-genealogy-v3.js', // MLM Genealogy V3 - ผังสายงานยกเครื่องใหม่
                'resources/js/zone-map.js', // แผนที่เขตผู้จัดการสายงาน (D3)
                'resources/js/pos/app.js', // POS PWA App
                'resources/js/taladsod/app.js', // ตลาดสดไทยพร๊อม - Fresh Market
            ],
            refresh: true,
        }),
    ],
    build: {
        rollupOptions: {
            output: {
                manualChunks: {
                    'threejs': ['three'],
                }
            }
        }
    },
    optimizeDeps: {
        include: ['three'],
    },
});
