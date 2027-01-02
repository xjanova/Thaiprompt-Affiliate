/**
 * ทดสอบการแปลง data ของ push → หน้าในแอป (เฉพาะ payload ของร้านตลาดไทยพร้อม / ไรเดอร์ที่เพิ่มใน wave 2)
 *
 * รัน: npx jest utils/__tests__/notificationRouting.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { carryFeeNet } from '../../components/rider/riderHelpers';
import {
  inboxNotificationData,
  riderFlowPath,
  routeForNotification,
  websitePathForNotification,
} from '../notificationRouting';

describe('routeForNotification — เรียกช่าง/บริการ + คำขอเปิดร้าน', () => {
  it('ช่าง (service_booking_provider_*) → หน้างานช่าง', () => {
    expect(routeForNotification({ type: 'service_booking_provider_new_booking', booking_id: 12, booking_number: 'SB-1' })).toBe(
      '/provider/job/12'
    );
    expect(routeForNotification({ type: 'service_booking_provider_booking_cancelled', booking_id: '7' })).toBe('/provider/job/7');
    expect(routeForNotification({ type: 'service_booking_provider_new_booking' })).toBe('/provider');
  });

  it('ลูกค้า (service_booking_*) → หน้าการจอง', () => {
    expect(routeForNotification({ type: 'service_booking_booking_accepted', booking_id: 12 })).toBe('/services/bookings/12');
    expect(routeForNotification({ type: 'service_booking_service_completed', booking_id: 3 })).toBe('/services/bookings/3');
    expect(routeForNotification({ type: 'service_booking_booking_cancelled' })).toBe('/services/bookings');
  });

  it('"ช่างกำลังเดินทาง" ส่งถึงลูกค้า → หน้าการจอง ไม่ใช่หน้างานของช่าง', () => {
    expect(routeForNotification({ type: 'service_booking_provider_on_way', booking_id: 12 })).toBe('/services/bookings/12');
  });

  it('ผลสมัครเป็นช่าง → /provider', () => {
    expect(routeForNotification({ type: 'service_provider_approved', provider_id: 4 })).toBe('/provider');
    expect(routeForNotification({ type: 'service_provider_rejected', provider_id: 4 })).toBe('/provider');
  });

  it('ผลคำขอเปิดร้าน → /merchant', () => {
    expect(routeForNotification({ type: 'seller_application' })).toBe('/merchant');
  });
});

describe('routeForNotification — ฝากซื้อ', () => {
  it('ไรเดอร์แจ้งราคา → ใบฝากซื้อของผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'brand_errand', errand_id: 9 })).toBe('/taladsod/errand/9');
    expect(routeForNotification({ type: 'brand_errand', errand_id: '9' })).toBe('/taladsod/errand/9');
    expect(routeForNotification({ type: 'brand_errand' })).toBe('/notifications');
  });

  it('ขั้นตอนไรเดอร์ของงานฝากซื้อ: ผู้ซื้อ → ใบฝากซื้อ · ไรเดอร์ → หน้างาน', () => {
    expect(routeForNotification({ type: 'delivery_update', role: 'buyer', job_id: 3, errand_id: 9 })).toBe('/taladsod/errand/9');
    expect(routeForNotification({ type: 'handover_completed', role: 'rider', job_id: 3, errand_id: 9 })).toBe('/rider-job-detail?id=3');
  });
});

describe('ค่าหิ้วหลังหักส่วนของระบบ', () => {
  it('ปัดเป็นสตางค์และไม่ติดลบ', () => {
    expect(carryFeeNet(50, 80)).toBe(40);
    expect(carryFeeNet(33.33, 80)).toBe(26.66);
    expect(carryFeeNet(-5, 80)).toBe(0);
  });
});

describe('routeForNotification — ใกล้หมดเดือนฟรีค่า GP', () => {
  it('ร้านตลาดไทยพร้อม → หน้ารายได้ร้าน · ร้าน e-commerce → หน้าสินค้าของร้าน (ไม่ตามลิงก์หน้าเว็บที่ server ส่ง)', () => {
    expect(
      routeForNotification({
        type: 'seller_gp_free_ending',
        event: 'gp_free_ending',
        shop_type: 'fresh',
        seller_id: 3,
        days_left: 7,
        url: 'https://main.thaiprompt.online/taladsod/seller/earnings',
      })
    ).toBe('/merchant/taladsod/earnings');
    expect(
      routeForNotification({
        type: 'seller_gp_free_ending',
        shop_type: 'store',
        store_id: 9,
        url: 'https://main.thaiprompt.online/seller/packages',
      })
    ).toBe('/merchant/products');
  });

  it('ข้อมูลไม่ครบก็ยังมีหน้าให้เปิด', () => {
    expect(routeForNotification({ type: 'seller_gp_free_ending', seller_id: '3' })).toBe('/merchant/taladsod/earnings');
    expect(routeForNotification({ type: 'seller_gp_free_ending' })).toBe('/merchant/products');
  });
});

describe('routeForNotification — เรื่องที่แอดมินตรวจ', () => {
  it('ร้าน → เปิดตรงเรื่องของออเดอร์นั้น (ร้าน e-commerce และตลาดไทยพร้อม)', () => {
    const base = { type: 'shop_order_case', role: 'seller', event: 'reason_needed', status: 'waiting_reason' };
    expect(routeForNotification({ ...base, case_id: 12, source: 'shop', order_id: 88 })).toBe(
      '/merchant/order-cases?source=shop&order_id=88&case=12'
    );
    // push ของ Expo ส่งตัวเลขมาเป็นข้อความได้
    expect(routeForNotification({ ...base, event: 'decided', case_id: '7', source: 'fresh-market', order_id: '5' })).toBe(
      '/merchant/order-cases?source=fresh-market&order_id=5&case=7'
    );
  });

  it('ข้อมูลไม่ครบ → หน้ารวม · admin → ไม่พาไปหน้าของร้าน', () => {
    expect(routeForNotification({ type: 'shop_order_case', role: 'seller', case_id: 12 })).toBe('/merchant/order-cases');
    expect(
      routeForNotification({
        type: 'shop_order_case',
        role: 'admin',
        event: 'admin_review',
        count: 2,
        case_id: 12,
        url: 'https://main.thaiprompt.online/admin/shop-order-cases',
      })
    ).toBe('/notifications');
  });
});

describe('routeForNotification — ร้านตลาดไทยพร้อม', () => {
  it('ออเดอร์ใหม่ของร้าน → หน้าออเดอร์ร้านพร้อมไฮไลต์', () => {
    expect(routeForNotification({ type: 'fresh_market_order', role: 'seller', order_id: 42, event: 'new_order' })).toBe(
      '/merchant/taladsod/orders?focus=42'
    );
    expect(routeForNotification({ type: 'fresh_market_order', role: 'seller' })).toBe('/merchant/taladsod/orders');
  });

  it('แอดมินอนุมัติ/ระงับร้าน (seller_account ไม่มี role) → หน้าจัดการร้านตลาดไทยพร้อม ไม่ใช่ออเดอร์ผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'fresh_market_order', event: 'seller_account', seller_id: 3, channel: 'orders' })).toBe(
      '/merchant/taladsod'
    );
  });

  it('push ของแอดมินไม่พาไปหน้าออเดอร์ผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'fresh_market_order', role: 'admin', order_id: 42, event: 'failed' })).toBe('/notifications');
  });

  it('ผู้ซื้อ → หน้าออเดอร์ของผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'fresh_market_order', role: 'buyer', order_id: 42 })).toBe('/taladsod/order/42');
    expect(routeForNotification({ type: 'fresh_market_order', role: 'buyer' })).toBe('/taladsod/orders');
  });

  it('delivery_update ตลาดไทยพร้อม (ไม่มี role) → หน้าออเดอร์ ซึ่งพาร้านไปหน้าออเดอร์ร้านเองตาม viewer_role', () => {
    expect(routeForNotification({ type: 'delivery_update', event: 'accepted', source_type: 'FreshMarketOrder', source_id: 9 })).toBe(
      '/taladsod/order/9'
    );
  });

  it('ร้านถูกปิดอัตโนมัติ → หน้าจัดการร้านตลาดไทยพร้อม', () => {
    expect(
      routeForNotification({ type: 'fresh_market_shop', event: 'auto_closed', reason: 'time_up', seller_id: 3, screen: 'merchant-taladsod' })
    ).toBe('/merchant/taladsod');
  });
});

describe('routeForNotification — ไรเดอร์', () => {
  it('ร้านย้ายจุดรับของ → หน้างานพร้อมป้ายเตือน', () => {
    expect(routeForNotification({ type: 'rider_job_update', event: 'pickup_moved', job_id: '7' })).toBe(
      '/rider-job-detail?id=7&moved=1'
    );
  });

  it('อัปเดตงานทั่วไป → หน้างาน', () => {
    expect(routeForNotification({ type: 'rider_job_update', event: 'cancelled', job_id: 7 })).toBe('/rider-job-detail?id=7');
  });
});

describe('routeForNotification — แชทออเดอร์ร้านค้า', () => {
  it('ร้านได้ข้อความจากลูกค้า (seller_order_message) → แท็บแชทของหน้าออเดอร์ร้าน', () => {
    expect(
      routeForNotification({ type: 'seller_order_message', role: 'seller', order_id: 15, message_id: 3, channel: 'messages' })
    ).toBe('/merchant/order/15?tab=chat');
    expect(routeForNotification({ type: 'seller_order_message' })).toBe('/merchant/orders?status=unread_chat');
  });

  it('order_message ที่ระบุ role=seller ยังพาไปหน้าร้าน', () => {
    expect(routeForNotification({ type: 'order_message', role: 'seller', order_id: 15 })).toBe('/merchant/order/15?tab=chat');
  });

  it('ผู้ซื้อได้ข้อความจากร้าน → แท็บแชทของหน้าคำสั่งซื้อผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'order_message', role: 'buyer', order_id: '15' })).toBe('/order/15?tab=chat');
  });

  it('payload เก่าที่ไม่มี role (ส่งหาผู้ซื้อเท่านั้น) → หน้าผู้ซื้อเหมือนเดิม', () => {
    expect(routeForNotification({ type: 'order_message', order_id: 15 })).toBe('/order/15?tab=chat');
  });

  it('role อื่นไม่พาไปหน้าผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'order_message', role: 'admin', order_id: 15 })).toBe('/notifications');
  });
});

describe('routeForNotification — ปลอดภัย', () => {
  it('url นอก allowlist ไม่พาไป', () => {
    expect(routeForNotification({ type: 'unknown', url: 'https://evil.example' })).toBe('/notifications');
    expect(routeForNotification({ type: 'unknown', url: '//evil.example' })).toBe('/notifications');
  });
});

describe('routeForNotification — ไรเดอร์รอบ 2 (ส่งมอบของ / ล็อกเรียก)', () => {
  it('ร้านได้ delivery_update ของออเดอร์ร้านค้า → หน้าออเดอร์ของร้าน (ไม่ใช่หน้าผู้ซื้อที่ขึ้น "ไม่พบคำสั่งซื้อนี้")', () => {
    expect(
      routeForNotification({ type: 'delivery_update', role: 'seller', event: 'picked_up', source_type: 'Order', source_id: 15 })
    ).toBe('/merchant/order/15');
    expect(
      routeForNotification({ type: 'delivery_update', recipient: 'seller', event: 'accepted', source_type: 'FreshMarketOrder', source_id: 9 })
    ).toBe('/merchant/taladsod/orders?focus=9');
  });

  it('delivery_update ไม่มี role → หน้าผู้ซื้อเหมือนเดิม (หน้านั้นพาร้านต่อไปหน้าร้านเอง)', () => {
    expect(routeForNotification({ type: 'delivery_update', event: 'accepted', source_type: 'Order', source_id: 15 })).toBe('/order/15');
  });

  it('ไรเดอร์ถึงหน้าบ้าน / วางของไว้ให้ → หน้ารับของของผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'handover_arrived', source: 'shop', order_id: 15 })).toBe('/handover/shop/15');
    expect(routeForNotification({ type: 'handover_auto_release_scheduled', source: 'fresh-market', order_id: '9' })).toBe(
      '/handover/fresh-market/9'
    );
  });

  it('รับของสำเร็จ → ผู้ซื้อ: หน้าออเดอร์ · ไรเดอร์: หน้างาน · ร้าน: หน้าออเดอร์ของร้าน', () => {
    expect(routeForNotification({ type: 'handover_completed', role: 'buyer', source: 'shop', order_id: 15, job_id: 7 })).toBe('/order/15');
    expect(routeForNotification({ type: 'handover_completed', role: 'rider', source: 'shop', order_id: 15, job_id: 7 })).toBe(
      '/rider-job-detail?id=7'
    );
    expect(routeForNotification({ type: 'handover_completed', role: 'seller', source: 'fresh-market', order_id: 9 })).toBe(
      '/merchant/taladsod/orders?focus=9'
    );
    expect(routeForNotification({ type: 'handover_resolved', source: 'fresh-market', order_id: 9 })).toBe('/taladsod/order/9');
    expect(routeForNotification({ type: 'handover_resolved', job_id: 7 })).toBe('/rider-job-detail?id=7');
  });

  it('เรื่องร้องเรียนถึงแอดมิน → ไม่พาไปหน้าผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'handover_disputed', source: 'shop', order_id: 15 })).toBe('/notifications');
    expect(routeForNotification({ type: 'handover_completed', role: 'admin', source: 'shop', order_id: 15 })).toBe('/notifications');
  });

  it('งานใหม่ทุกแบบ → หน้างานใบนั้นทันที · ไม่มีเลขงาน/เลขเพี้ยน → รายการงาน', () => {
    expect(routeForNotification({ type: 'rider_job_offer', job_id: 7, locked: true })).toBe('/rider-job-detail?id=7');
    expect(routeForNotification({ type: 'rider_job_offer', job_id: 7, locked: '1' })).toBe('/rider-job-detail?id=7');
    expect(routeForNotification({ type: 'rider_job_offer', job_id: 7 })).toBe('/rider-job-detail?id=7');
    expect(routeForNotification({ type: 'rider_job_offer', job_id: '7', screen: 'rider-jobs' })).toBe('/rider-job-detail?id=7');
    expect(routeForNotification({ type: 'rider_job_offer' })).toBe('/rider-jobs');
    expect(routeForNotification({ type: 'rider_job_offer', job_id: '7/../../admin' })).toBe('/rider-jobs');
  });

  it('ทุก push ปลายทางอยู่ใน allowlist จริง', () => {
    for (const type of ['delivery_update', 'handover_arrived', 'handover_completed']) {
      for (const role of ['buyer', 'rider', 'seller', '']) {
        const path = routeForNotification({ type, role, source: 'shop', order_id: 15, job_id: 7 });
        expect(path.startsWith('/')).toBe(true);
        expect(path.startsWith('//')).toBe(false);
      }
    }
  });

  it('หน้าใหม่อยู่ใน allowlist (data.url)', () => {
    expect(routeForNotification({ url: '/riders/nearby' })).toBe('/riders/nearby');
    expect(routeForNotification({ url: '/profile-photo' })).toBe('/profile-photo');
    expect(routeForNotification({ url: '/handover/shop/15' })).toBe('/handover/shop/15');
  });
});

describe('routeForNotification — ลำดับ role → screen → เดา (FIXES §A5 / L2)', () => {
  it('role มาก่อน screen: ไรเดอร์ได้ push ที่ screen=order → ยังไปหน้างานของไรเดอร์', () => {
    expect(routeForNotification({ type: 'handover_completed', role: 'rider', screen: 'order', source: 'shop', order_id: 15, job_id: 7 })).toBe(
      '/rider-job-detail?id=7'
    );
  });

  it('delivery_update ตาม role ของผู้รับแต่ละคน', () => {
    const base = { type: 'delivery_update', event: 'picked_up', source_type: 'Order', source_id: 15, job_id: 7 };
    expect(routeForNotification({ ...base, role: 'buyer' })).toBe('/order/15');
    expect(routeForNotification({ ...base, role: 'seller' })).toBe('/merchant/order/15');
    expect(routeForNotification({ ...base, role: 'rider' })).toBe('/rider-job-detail?id=7');
    const fm = { type: 'delivery_update', event: 'accepted', source: 'fresh-market', order_id: 9, job_id: 4 };
    expect(routeForNotification({ ...fm, role: 'buyer' })).toBe('/taladsod/order/9');
    expect(routeForNotification({ ...fm, role: 'seller' })).toBe('/merchant/taladsod/orders?focus=9');
  });

  it('ผู้ซื้อได้ handover_arrived → หน้ารับของ · ร้าน/ไรเดอร์ไม่ไปหน้ารับของของผู้ซื้อ', () => {
    const base = { type: 'handover_arrived', source: 'fresh-market', order_id: 9, job_id: 4 };
    expect(routeForNotification({ ...base, role: 'buyer' })).toBe('/handover/fresh-market/9');
    expect(routeForNotification({ ...base, role: 'seller' })).toBe('/merchant/taladsod/orders?focus=9');
    expect(routeForNotification({ ...base, role: 'rider' })).toBe('/rider-job-detail?id=4');
  });

  it('role=admin ไม่พาไปหน้าผู้ซื้อแม้ screen จะบอก order', () => {
    expect(routeForNotification({ type: 'delivery_update', role: 'admin', screen: 'order', source: 'shop', order_id: 15 })).toBe(
      '/notifications'
    );
  });

  it('ไม่มี role → ใช้ data.screen', () => {
    const base = { source: 'shop', order_id: 15, job_id: 7 };
    expect(routeForNotification({ ...base, type: 'handover_completed', screen: 'rider-job-detail' })).toBe('/rider-job-detail?id=7');
    expect(routeForNotification({ ...base, type: 'handover_completed', screen: 'merchant-order' })).toBe('/merchant/order/15');
    expect(routeForNotification({ ...base, type: 'handover_resolved', screen: 'order' })).toBe('/order/15');
    expect(routeForNotification({ ...base, type: 'handover_auto_release_scheduled', screen: 'order-handover' })).toBe('/handover/shop/15');
    expect(
      routeForNotification({ type: 'handover_completed', screen: 'merchant-order', source: 'fresh-market', order_id: 9 })
    ).toBe('/merchant/taladsod/orders?focus=9');
  });

  it('screen ที่ไม่รู้จัก → เดาแบบเดิม', () => {
    expect(routeForNotification({ type: 'handover_arrived', screen: 'something-new', source: 'shop', order_id: 15 })).toBe('/handover/shop/15');
  });

  it('order-handover แต่ไม่รู้แหล่งออเดอร์ → หน้าออเดอร์ (ไม่สร้าง path ผิด)', () => {
    expect(routeForNotification({ type: 'handover_arrived', screen: 'order-handover', order_id: 15 })).toBe('/order/15');
  });

  it('riderFlowPath คืน null ให้แอดมิน (ใช้ data.url ที่ปลอดภัยแทน)', () => {
    expect(riderFlowPath('handover_disputed', { source: 'shop', order_id: 15 }, 'admin')).toBeNull();
    expect(routeForNotification({ type: 'handover_disputed', role: 'admin', url: '/support' })).toBe('/support');
    expect(routeForNotification({ type: 'handover_disputed', role: 'admin', url: 'https://evil.example' })).toBe('/notifications');
  });
});

describe('routeForNotification — ผลยืนยันตัวตน (eKYC)', () => {
  it('kyc_result → หน้าผลยืนยันตัวตน (ไม่เชื่อ path จาก payload)', () => {
    expect(routeForNotification({ type: 'kyc_result', decision: 'approved' })).toBe('/ekyc/result');
    expect(routeForNotification({ type: 'kyc_result', url: '//evil.example' })).toBe('/ekyc/result');
  });

  it('data.url ที่ชี้หน้า eKYC ผ่าน allowlist', () => {
    expect(routeForNotification({ type: 'general', url: '/ekyc' })).toBe('/ekyc');
  });
});

describe('routeForNotification — 🎁 ของขวัญ / 🏅 ของแต่งเกียรติยศ', () => {
  it('ได้รับของแต่ง (screen=gift-wardrobe) → ตู้ของแต่ง', () => {
    expect(routeForNotification({ type: 'gift_received', screen: 'gift-wardrobe', gift_send_id: 3 })).toBe('/gift-wardrobe');
  });

  it('ไรเดอร์ได้ทิป → หน้ารายได้ไรเดอร์ · คนอื่น → ประวัติกระเป๋าเงิน', () => {
    expect(routeForNotification({ type: 'gift_received', screen: 'rider-earnings' })).toBe('/rider-earnings');
    expect(routeForNotification({ type: 'gift_received', screen: 'wallet' })).toBe('/wallet-history');
  });
});

describe('routeForNotification — แชท/โทรระหว่างออเดอร์', () => {
  it('ข้อความใหม่ / โทรไม่ได้รับ → ห้องแชทของออเดอร์', () => {
    expect(routeForNotification({ type: 'order_chat_message', order_type: 'fresh-market', order_id: 15 })).toBe('/order-chat/fresh-market/15');
    expect(routeForNotification({ type: 'order_call_missed', order_type: 'shop', order_id: '9', call_id: 3 })).toBe('/order-chat/shop/9');
    expect(routeForNotification({ type: 'order_chat_message', order_type: 'service', order_id: 21 })).toBe('/order-chat/service/21');
  });

  it('สายเข้า → ห้องแชทพร้อมจอรับสาย', () => {
    expect(routeForNotification({ type: 'order_call', event: 'ringing', order_type: 'shop', order_id: 9, call_id: 42 })).toBe(
      '/order-chat/shop/9?call=42'
    );
  });

  it('ชนิดออเดอร์แปลก / ไม่มีเลขออเดอร์ → หน้าแจ้งเตือน', () => {
    expect(routeForNotification({ type: 'order_chat_message', order_type: 'evil', order_id: 1 })).toBe('/notifications');
    expect(routeForNotification({ type: 'order_call', order_type: 'shop' })).toBe('/notifications');
  });
});

describe('routeForNotification — แชทผู้จัดการเขต (ในแอป ไม่ส่งไปเว็บ)', () => {
  it('ข้อความใหม่ → ห้องแชทกับผู้ส่ง', () => {
    expect(routeForNotification({ type: 'zone_chat', sender_id: 42, message_id: 7, amp_code: '1001' })).toBe('/zone-map/chat/42');
    expect(routeForNotification({ type: 'zone_chat', sender_id: '8', url: 'https://main.thaiprompt.online/user/zone-map?chat=8' })).toBe(
      '/zone-map/chat/8'
    );
  });

  it('ไม่มีผู้ส่ง / ผู้ส่งผิดรูป → รายการแชท', () => {
    expect(routeForNotification({ type: 'zone_chat' })).toBe('/zone-map/chat');
    expect(routeForNotification({ type: 'zone_chat', sender_id: '../x' })).toBe('/zone-map/chat');
  });
});

describe('แจ้งเตือนเรื่องเงิน / ร้าน / เขต — server แนบแค่ลิงก์หน้าเว็บ', () => {
  const web = 'https://main.thaiprompt.online';

  it.each([
    ['deposit', '/user/wallet', '/wallet-history'],
    ['transfer', '/user/wallet/transactions', '/wallet-history'],
    ['debt', '/user/wallet/debts', '/wallet-history'],
    ['order_refunded', '/user/wallet', '/wallet-history'],
    ['seller_earning_paid', '/seller/wallet', '/wallet-history'],
    ['withdrawal', '/user/wallet/withdrawals', '/wallet-withdraw'],
    ['wallet_security', '/user/wallet', '/wallet-withdraw'],
    ['wallet', '/user/wallet/payment-methods', '/wallet-withdraw'],
    ['wallet', '/user/wallet', '/wallet-history'],
    ['rider_earning', '/user/rider/earnings', '/rider-earnings'],
    ['rider_deposit', '/user/rider', '/rider'],
    ['seller_store_status', '/seller/dashboard', '/merchant'],
    ['zone_claim', '/user/zone-map', '/zone-map'],
    ['kyc', '/user/kyc/create', '/ekyc/result'],
  ])('%s (%s) → %s', (type, url, expected) => {
    expect(routeForNotification({ type, url: `${web}${url}` })).toBe(expected);
  });

  it('งานของแอดมิน (ลิงก์ /admin) → ไม่พาไปหน้าของตัวแอดมินเอง', () => {
    expect(routeForNotification({ type: 'withdrawal', url: `${web}/admin/wallet/withdrawals/3` })).toBe('/notifications');
    expect(routeForNotification({ type: 'kyc', url: '/admin/kyc/3' })).toBe('/notifications');
  });

  it('ลูกค้ารีวิวร้าน → ออเดอร์ที่ถูกรีวิว', () => {
    expect(routeForNotification({ type: 'seller_review', source: 'shop', order_id: 5 })).toBe('/merchant/order/5');
    expect(routeForNotification({ type: 'seller_review', source: 'fresh-market', order_id: 6 })).toBe('/merchant/taladsod/orders?focus=6');
    expect(routeForNotification({ type: 'seller_review', source: 'shop', order_id: null })).toBe('/merchant');
  });

  it('คืนเงินบิลที่ปิดแล้ว → ออเดอร์ใบนั้น', () => {
    expect(routeForNotification({ type: 'order_payment_refunded', order_id: 8 })).toBe('/order/8');
  });
});

describe('ตั๋วช่วยเหลือ — ตั๋วบนเว็บ (Ticket) กับตั๋วของแอป (SupportTicket) คนละตาราง', () => {
  const web = 'https://main.thaiprompt.online';
  /** data ที่ NotificationService::notifyTicketReply แนบมาจริง — ไม่มีเลขตั๋ว มีแต่ในลิงก์ */
  const reply = { ticket_number: 'TK-1', subject: 'ร้องเรียน', reply_preview: 'รับเรื่องแล้ว' };

  it('push: ทีมงานตอบตั๋วบนเว็บ → เปิดตั๋วใบนั้นบนเว็บ ไม่ไป /support', () => {
    const data = { ...reply, type: 'ticket', notification_id: 9, url: `${web}/user/tickets/42` };
    expect(websitePathForNotification(data)).toBe('/user/tickets/42');
    expect(routeForNotification(data)).toBe('/notifications');
  });

  it('กล่องแจ้งเตือน: ลิงก์อยู่ใน actionUrl ของแถว → ตั๋วใบเดียวกัน', () => {
    const data = inboxNotificationData({
      type: 'ticket',
      data: { ...reply, source_notification_id: 9, source_type: 'ticket' },
      actionUrl: `${web}/user/tickets/42`,
    });
    expect(websitePathForNotification(data)).toBe('/user/tickets/42');
    expect(routeForNotification(data)).toBe('/notifications');
  });

  it.each([
    ['/user/tickets/7', '/user/tickets/7'],
    [`${web}/user/tickets/7/`, '/user/tickets/7'],
    [`${web}/user/tickets/7?from=bell#reply`, '/user/tickets/7'],
    [`${web}/user/tickets`, '/user/tickets'],
    ['/user/tickets/0', '/user/tickets'],
  ])('%s → %s', (url, expected) => {
    expect(websitePathForNotification({ type: 'ticket', url })).toBe(expected);
  });

  it('หยิบแค่เลขตั๋วจากลิงก์ ไม่ส่งโดเมนหรือ path แปลกไปต่อ', () => {
    expect(websitePathForNotification({ type: 'ticket', url: 'https://evil.example/user/tickets/7' })).toBe('/user/tickets/7');
    expect(websitePathForNotification({ type: 'ticket', url: 'https://evil.example/x?u=/user/tickets/7' })).toBeNull();
    expect(websitePathForNotification({ type: 'ticket', url: '/user/tickets/7/../../wallet' })).toBeNull();
    expect(websitePathForNotification({ type: 'ticket', url: 'javascript:/user/tickets/7' })).toBeNull();
  });

  it('ตั๋วของแอป (ไม่มีลิงก์ตั๋วบนเว็บ) → /support ตามเดิม', () => {
    for (const data of [{ type: 'ticket' }, { type: 'ticket', ticket_id: 5 }, { type: 'ticket', url: '/support' }]) {
      expect(websitePathForNotification(data)).toBeNull();
      expect(routeForNotification(data)).toBe('/support');
    }
  });

  it('ตั๋วที่แจ้งทีมงาน (ลิงก์ /admin) → ไม่เปิดเว็บ ไม่ไป /support', () => {
    const data = { type: 'ticket', url: `${web}/admin/tickets/42` };
    expect(websitePathForNotification(data)).toBeNull();
    expect(routeForNotification(data)).toBe('/notifications');
  });

  it('ชนิดอื่นไม่เปิดเว็บ', () => {
    expect(websitePathForNotification({ type: 'deposit', url: `${web}/user/wallet` })).toBeNull();
    expect(websitePathForNotification(null)).toBeNull();
  });
});

describe('แจ้งเตือนที่หน้าอยู่บนเว็บที่เดียว — ประชุม / งานผู้จัดการเขต', () => {
  const site = 'https://main.thaiprompt.online';

  it('คำเชิญประชุม → ห้องนั้นบนเว็บ (หยิบแค่รหัสห้อง)', () => {
    expect(websitePathForNotification({ type: 'meeting_invite', url: `${site}/meeting/abc123xyz?openExternalBrowser=1` })).toBe('/meeting/abc123xyz');
    expect(websitePathForNotification({ type: 'meeting_invite', url: 'https://evil.example/x' })).toBe('/meeting/calendar');
    expect(websitePathForNotification({ type: 'meeting_invite' })).toBe('/meeting/calendar');
  });

  it('งานและประกาศจาก CEO → แผงผู้จัดการเขตบนเว็บ', () => {
    expect(websitePathForNotification({ type: 'leadership_task', task_id: 3 })).toBe('/user/zone-office/tasks');
    expect(websitePathForNotification({ type: 'leadership_announcement' })).toBe('/user/zone-office/announcements');
  });
});

describe('inboxNotificationData — กล่องแจ้งเตือนเก็บชนิดแบบย่อ', () => {
  const open = (type: string, data: Record<string, unknown>, actionUrl?: string) =>
    routeForNotification(inboxNotificationData({ type, data, actionUrl }));

  it('ของร้านไม่พาไปหน้าออเดอร์ของผู้ซื้อ', () => {
    expect(open('order', { source_notification_id: 1, source_type: 'seller_earning_paid', order_number: 'A1' })).toBe('/wallet-history');
    expect(open('order', { source_notification_id: 2, source_type: 'seller_application' })).toBe('/merchant');
    expect(open('order', { source_notification_id: 3, source_type: 'seller_gp_free_ending', shop_type: 'fresh', seller_id: 4 })).toBe(
      '/merchant/taladsod/earnings'
    );
    // ของในสต็อกไม่พอ (NotificationService::notifyOrderStockShort) — data ไม่มี type
    expect(open('order', { source_notification_id: 4, source_type: 'shop_order', role: 'seller', order_id: 12 })).toBe('/merchant/order/12');
  });

  it('ชนิดจริงชนะ type ที่เป็นข้อมูลของเรื่องนั้น', () => {
    expect(open('system', { source_notification_id: 5, source_type: 'kyc', type: 'ekyc' })).toBe('/ekyc/result');
  });

  it('แถวที่ไม่ได้คัดลอกจากเว็บ → ใช้ data.type แล้วค่อย type ของแถว (source_type = ชื่อคลาสออเดอร์)', () => {
    expect(open('rider', { type: 'delivery_update', source_type: 'Order', source_id: 7 })).toBe('/order/7');
    expect(open('ticket', {})).toBe('/support');
    expect(open('order', { source_notification_id: 4, source_type: 'brand_errand', errand_id: 9 })).toBe('/taladsod/errand/9');
    expect(routeForNotification(inboxNotificationData({ type: 'general' }))).toBe('/notifications');
  });
});

describe('routeForNotification — ลูกค้าโทรสอบถามร้าน', () => {
  it('สายกำลังเรียก → จอรับสาย', () => {
    expect(routeForNotification({ type: 'order_call', event: 'ringing', order_type: 'inquiry', order_id: 3, call_id: 42 })).toBe(
      '/shop-call/incoming?call=42'
    );
  });

  it('ไม่ได้รับ / รับจากเครื่องอื่นแล้ว / ไม่มีเลขสาย → รายการสาย', () => {
    expect(routeForNotification({ type: 'order_call_missed', order_type: 'inquiry', order_id: 3, call_id: 42 })).toBe('/merchant/calls');
    expect(routeForNotification({ type: 'order_call', event: 'settled', order_type: 'inquiry', call_id: 42 })).toBe('/merchant/calls');
    expect(routeForNotification({ type: 'order_call', event: 'ringing', order_type: 'inquiry' })).toBe('/merchant/calls');
  });
});
