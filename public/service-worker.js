/**
 * Service Worker สำหรับ TP-Affiliate PWA
 *
 * คุณสมบัติ:
 * - Cache static assets (CSS, JS, fonts, images)
 * - Cache navigation pages สำหรับ offline
 * - Network-first สำหรับ API requests
 * - Offline fallback page
 * - Push notifications support
 * - Background sync
 *
 * @version 2.0.0 - อัพเกรดเป็น full PWA
 */

// v3 (2026-09-26): เปลี่ยนโลโก้/ไอคอนเป็นแบรนด์ Thai Prompt — เปลี่ยนเวอร์ชันเพื่อล้าง /favicon.ico เก่าที่ค้างใน cache
// v4 (2026-09-27): หน้า /offline เป็นธีมโนวา — เปลี่ยนเวอร์ชันให้ cache หน้าใหม่ + รูปตะเกียงของหน้า offline
// v5 (2026-12-18): ไม่เก็บหน้าหลังบ้าน/หน้าล็อกอินลงเครื่อง + ไอคอน maskable — เปลี่ยนเวอร์ชันเพื่อล้างหน้าแอดมินที่เคยถูก cache ไว้
// v6 (2026-12-23): ไม่เก็บคลังเอกสารการตลาด (มีไฟล์เฉพาะกลุ่ม) และไม่เก็บหน้าที่เซิร์ฟเวอร์สั่ง no-store
const CACHE_VERSION = 'v6';
const STATIC_CACHE = `tp-static-${CACHE_VERSION}`;
const PAGES_CACHE = `tp-pages-${CACHE_VERSION}`;
const API_CACHE = `tp-api-${CACHE_VERSION}`;

/** Static assets ที่ต้อง pre-cache ตอน install */
const PRECACHE_ASSETS = [
    '/offline',
    '/images/nova/deco/lamp.webp',
    '/images/brand/favicon.ico',
    '/images/brand/android-chrome-192.png',
    '/images/brand/maskable-192.png',
];

/**
 * หน้าที่ห้ามเก็บสำเนาลงเครื่อง (มีข้อมูลสมาชิก/ฟอร์มที่มี CSRF token)
 * SW คุม scope '/' ทั้งเว็บ — ถ้าไม่กันไว้ หน้าแอดมินที่เปิดสำเร็จจะถูก cache แล้วโผล่ตอนออฟไลน์ให้คนที่ใช้เครื่องต่อเห็น
 * หน้าพวกนี้ยังได้ network-first + หน้า /offline เหมือนเดิม แค่ไม่ cache.put / ไม่ดึงจาก cache
 */
const PRIVATE_PAGE_PREFIXES = ['/admin', '/login', '/register', '/logout', '/password', '/two-factor', '/business-card', '/user/business-card', '/user/marketing/library', '/qr-barcode', '/q'];

/** URL patterns สำหรับ API caching */
const API_PATTERNS = [
    '/user/notifications/unread',
    '/seller/notifications/unread',
];

/** Cache expiry สำหรับ API responses */
const API_CACHE_EXPIRY = 5 * 60 * 1000; // 5 นาที

/** Cache expiry สำหรับ pages */
const PAGE_CACHE_EXPIRY = 30 * 60 * 1000; // 30 นาที

/** Max items ใน dynamic caches */
const MAX_CACHE_ITEMS = 50;

/**
 * Install event - pre-cache static assets
 */
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE).then((cache) => {
            return cache.addAll(PRECACHE_ASSETS).catch((err) => {
                console.warn('SW: บาง assets pre-cache ไม่ได้:', err);
            });
        })
    );
    self.skipWaiting();
});

/**
 * Activate event - ลบ cache เก่า
 */
self.addEventListener('activate', (event) => {
    const validCaches = [STATIC_CACHE, PAGES_CACHE, API_CACHE];

    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames
                    .filter((name) => !validCaches.includes(name))
                    .map((name) => caches.delete(name))
            );
        })
    );

    return self.clients.claim();
});

/**
 * Fetch event - จัดการ caching strategies
 */
self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    // ข้าม non-GET requests
    if (request.method !== 'GET') return;

    // ข้าม chrome-extension, ws, etc.
    if (!url.protocol.startsWith('http')) return;

    // ข้าม third-party requests (fonts.googleapis, cdnjs, etc.) - ใช้ browser cache ปกติ
    if (url.origin !== self.location.origin) {
        // Cache Google Fonts stylesheets/files เท่านั้น
        if (url.hostname === 'fonts.googleapis.com' || url.hostname === 'fonts.gstatic.com') {
            event.respondWith(staleWhileRevalidate(request, STATIC_CACHE));
        }
        return;
    }

    // API requests - Network first + cache fallback
    if (isApiRequest(url)) {
        event.respondWith(networkFirst(request, API_CACHE, API_CACHE_EXPIRY));
        return;
    }

    // Static assets (css, js, images, fonts) - Cache first
    if (isStaticAsset(url)) {
        event.respondWith(cacheFirst(request, STATIC_CACHE));
        return;
    }

    // Navigation requests (HTML pages) - Network first + offline fallback
    if (request.mode === 'navigate') {
        event.respondWith(networkFirstWithOffline(request));
        return;
    }
});

/**
 * ตรวจสอบว่าเป็น API request หรือไม่
 */
function isApiRequest(url) {
    return API_PATTERNS.some((pattern) => url.pathname.includes(pattern))
        || url.pathname.startsWith('/api/');
}

/**
 * ตรวจสอบว่าเป็น static asset หรือไม่
 */
function isStaticAsset(url) {
    return url.pathname.startsWith('/build/')
        || url.pathname.startsWith('/images/')
        || url.pathname.startsWith('/icons/')
        || url.pathname.match(/\.(css|js|woff2?|ttf|eot|svg|png|jpg|jpeg|gif|ico|webp)$/);
}

/**
 * Cache-First Strategy - สำหรับ static assets
 * ดึงจาก cache ก่อน ถ้าไม่มีค่อย fetch จาก network
 */
async function cacheFirst(request, cacheName) {
    const cached = await caches.match(request);
    if (cached) return cached;

    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(cacheName);
            cache.put(request, response.clone());
        }
        return response;
    } catch (error) {
        return new Response('', { status: 408 });
    }
}

/**
 * Network-First Strategy - สำหรับ API requests
 */
async function networkFirst(request, cacheName, expiry) {
    try {
        const response = await fetch(request);

        if (response.ok) {
            const cache = await caches.open(cacheName);
            const headers = new Headers(response.headers);
            headers.set('sw-cached-at', Date.now().toString());
            const cachedResponse = new Response(response.clone().body, {
                status: response.status,
                statusText: response.statusText,
                headers,
            });
            cache.put(request, cachedResponse);
            trimCache(cacheName, MAX_CACHE_ITEMS);
        }

        return response;
    } catch (error) {
        const cached = await caches.match(request);
        if (cached) {
            const cachedAt = parseInt(cached.headers.get('sw-cached-at') || '0');
            if (Date.now() - cachedAt < expiry) {
                return cached;
            }
        }

        return new Response(
            JSON.stringify({
                success: false,
                message: 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ (offline)',
                data: null,
            }),
            { status: 503, headers: { 'Content-Type': 'application/json' } }
        );
    }
}

/**
 * Network-First + Offline Fallback - สำหรับ navigation
 */
function isPrivatePage(url) {
    return PRIVATE_PAGE_PREFIXES.some((prefix) => url.pathname === prefix || url.pathname.startsWith(prefix + '/'));
}

async function networkFirstWithOffline(request) {
    const isPrivate = isPrivatePage(new URL(request.url));

    try {
        const response = await fetch(request);

        // Cache API ไม่สนใจ no-store เอง ต้องเช็คตรงนี้
        const noStore = (response.headers.get('Cache-Control') || '').includes('no-store');
        if (response.ok && !isPrivate && !noStore) {
            // Cache หน้าที่โหลดสำเร็จ
            const cache = await caches.open(PAGES_CACHE);
            cache.put(request, response.clone());
            trimCache(PAGES_CACHE, MAX_CACHE_ITEMS);
        }

        return response;
    } catch (error) {
        // ลองหาจาก cache (หน้าส่วนตัวไม่เคยถูก cache — ข้ามไปหน้า offline เลย)
        const cached = isPrivate ? null : await caches.match(request);
        if (cached) return cached;

        // แสดงหน้า offline
        const offlinePage = await caches.match('/offline');
        if (offlinePage) return offlinePage;

        return new Response(
            '<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;box-sizing:border-box;background:linear-gradient(180deg,#0d1b3d,#060b1c);color:#fbf6ea;font-family:system-ui,sans-serif;text-align:center"><div><h2 style="color:#f5d27f;margin:0 0 10px">ไม่มีอินเทอร์เน็ต</h2><p style="color:rgba(246,239,221,.75);margin:0">กรุณาเชื่อมต่ออินเทอร์เน็ตแล้วลองใหม่</p><button onclick="location.reload()" style="margin-top:24px;padding:12px 32px;background:linear-gradient(180deg,#fbe3a8,#d4a64a);color:#1a1405;border:none;border-radius:999px;font-size:16px;font-weight:600;cursor:pointer">ลองใหม่</button></div></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
    }
}

/**
 * Stale-While-Revalidate Strategy - สำหรับ fonts
 */
async function staleWhileRevalidate(request, cacheName) {
    const cached = await caches.match(request);

    const fetchPromise = fetch(request).then((response) => {
        if (response.ok) {
            const cache = caches.open(cacheName);
            cache.then((c) => c.put(request, response.clone()));
        }
        return response;
    }).catch(() => cached);

    return cached || fetchPromise;
}

/**
 * จำกัดจำนวน items ใน cache
 */
async function trimCache(cacheName, maxItems) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    if (keys.length > maxItems) {
        await cache.delete(keys[0]);
        trimCache(cacheName, maxItems);
    }
}

/**
 * Background Sync
 */
self.addEventListener('sync', (event) => {
    if (event.tag === 'sync-notifications') {
        event.waitUntil(syncData('notifications'));
    }
});

async function syncData(type) {
    if (type === 'notifications') {
        const promises = API_PATTERNS.filter((u) => u.includes('notifications')).map((url) =>
            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            })
                .then((r) => {
                    if (r.ok) return caches.open(API_CACHE).then((c) => c.put(url, r.clone()));
                })
                .catch(() => {})
        );
        await Promise.all(promises);
    }
}

/**
 * Push Notification Handler
 */
self.addEventListener('push', (event) => {
    const data = event.data ? event.data.json() : {};

    const options = {
        body: data.message || 'คุณมีการแจ้งเตือนใหม่',
        icon: '/images/brand/android-chrome-192.png',
        badge: '/images/brand/favicon-32.png',
        vibrate: [200, 100, 200],
        tag: data.id || 'notification',
        requireInteraction: data.is_important || false,
        data: { url: data.action_url || '/user/dashboard' },
    };

    event.waitUntil(
        self.registration.showNotification(data.title || 'Thai Prompt', options)
    );
});

/**
 * Notification Click Handler
 */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const urlToOpen = event.notification.data?.url || '/user/dashboard';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if (client.url.includes(urlToOpen) && 'focus' in client) {
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(urlToOpen);
            }
        })
    );
});

/**
 * Message Handler
 */
self.addEventListener('message', (event) => {
    if (event.data.action === 'skipWaiting') {
        self.skipWaiting();
    }
    if (event.data.action === 'clearCache') {
        event.waitUntil(
            Promise.all([
                caches.delete(STATIC_CACHE),
                caches.delete(PAGES_CACHE),
                caches.delete(API_CACHE),
            ])
        );
    }
});
