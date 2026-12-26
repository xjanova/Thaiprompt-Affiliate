/**
 * ถอน Service Worker ของหน้า POS ออฟไลน์เดิม (2026-12-23)
 *
 * หน้า /pos/app เคยติดตั้งตัวนี้ไว้ให้ดูแลทุกหน้าใน /pos/ และเก็บหน้าขายเก่าไว้ในแคช
 * เครื่องที่เคยเปิดหน้านั้นจะโหลดไฟล์นี้ไปแทน → ล้างแคชของ POS แล้วถอนตัวเองออก
 * ห้ามลบไฟล์นี้: ถ้าได้ 404 เบราว์เซอร์จะใช้ตัวเก่าต่อไป
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names.filter((name) => name.startsWith('pos-')).map((name) => caches.delete(name)));
        await self.registration.unregister();
    })());
});
