/**
 * ตัวสร้างเมทริกซ์ QR และบาร์โค้ด รวมเป็นไฟล์เดียวเก็บในเว็บเราเอง (ไม่โหลดจาก CDN — ลิงก์ CDN เดิมตายไปแล้วทั้งหน้าใช้ไม่ได้)
 *
 * สร้างไฟล์ใหม่ด้วย: npm run build:qr-libs → public/theme-nova/vendor/qr-libs.js
 */
import { create } from 'qrcode/lib/core/qrcode.js';
import JsBarcode from 'jsbarcode';

window.TPQrLibs = { create, JsBarcode };
