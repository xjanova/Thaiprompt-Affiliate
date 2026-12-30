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
                'resources/css/analytics.css', // หน้าวิเคราะห์ในโครงที่ไม่ได้ใช้ธีมหลัก (โรงแรม)
                'resources/css/storefront-aurora.css', // กระจก + 3D หนา + ลาวาแลมป์ (โหลดเฉพาะหน้าร้าน)
                'resources/js/app.js',
                'resources/js/service-worker-register.js', // Service Worker
                'resources/js/echo-setup.js', // Laravel Echo
                'resources/js/echo.js', // Laravel Echo ของจอลูกค้า POS
                'resources/js/workflow-diagram.js', // n8n-style Workflow Diagram
                'resources/js/mlm-genealogy-v3.js', // MLM Genealogy V3 - ผังสายงานยกเครื่องใหม่
                'resources/js/zone-map.js', // แผนที่เขตผู้จัดการสายงาน (D3)
                'resources/js/zone-nearby.js', // ผู้จัดการเขตใกล้คุณ (ผู้ใช้ทั่วไป)
                'resources/css/meeting.css', // ห้องประชุมไทยพร้อม (3 ธีม)
                'resources/js/meeting/room.js', // ห้องประชุมไทยพร้อม (LiveKit)
                'resources/js/taladsod/app.js', // ตลาดไทยพร้อม - Fresh Market
            ],
            refresh: true,
        }),
    ],
});
