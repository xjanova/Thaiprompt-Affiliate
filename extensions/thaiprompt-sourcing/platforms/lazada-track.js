/**
 * เช็กคำสั่งซื้อที่ Lazada: สถานะสินค้า บริษัทขนส่ง และเลขพัสดุ
 * อ่านอย่างเดียว และไม่เก็บชื่อ เบอร์ ที่อยู่ หรือรูปถ่ายตอนส่งของที่อยู่ในหน้าเดียวกัน
 */
import { clearWorkerTab } from '../lib/tab.js';
import { JobError } from '../lib/util.js';

const ORDER_URL = 'https://my.lazada.co.th/customer/order/view/?tradeOrderId=';
const MAX_PARCELS = 5;

/** ลิงก์หน้าติดตามพัสดุของ Lazada สร้างใหม่จากรหัสสองตัว ไม่เปิดลิงก์จากหน้าเว็บตรง ๆ */
export function parcelUrl(link) {
  let url;
  try {
    url = new URL(link, ORDER_URL);
  } catch {
    return null;
  }
  const [order, parcel] = ['fulfillmentOrderId', 'fulfillmentOrderPackageId'].map((key) => url.searchParams.get(key) ?? '');
  if (url.hostname !== 'my.lazada.co.th' || !/^[A-Z]{2}\d+$/.test(order) || !/^[A-Z]{2}\d+$/.test(parcel)) return null;
  return `https://my.lazada.co.th/customer/logisticDetail/view/?fulfillmentOrderId=${order}&fulfillmentOrderPackageId=${parcel}`;
}

// ---------------------------------------------------------------- ฟังก์ชันที่ฉีดเข้าหน้าเว็บ (ห้ามอ้างตัวแปรข้างนอก)

function pageOrder(orderNo) {
  const data = window.__initData__?.module?.data;
  if (!data || new URLSearchParams(location.search).get('tradeOrderId') !== orderNo) return null;
  const fields = (prefix) => Object.keys(data).filter((key) => key.startsWith(prefix)).map((key) => data[key]?.fields ?? {});
  return {
    items: fields('orderItem_').map((item) => ({
      item_id: String(item.itemId ?? ''), sku_id: String(item.skuId ?? ''), status: String(item.status ?? '').slice(0, 60),
    })),
    links: fields('packageShippingInfo_').map((parcel) => String(parcel.trackingPackage?.trackingUrl ?? '')).filter(Boolean),
  };
}

function pageParcel() {
  const data = window.__initData__?.module?.data;
  if (!data) return null;
  const first = (prefix) => data[Object.keys(data).find((key) => key.startsWith(prefix))]?.fields;
  const courier = first('courierInfo_');
  const steps = first('logisticProcessBar_')?.logisticProcessNodeVOS ?? [];
  const latest = first('timeLine_')?.trackingList?.[0];
  const status = String(data.root_root?.fields?.logisticsPackageStatus ?? '');
  if (!courier && !steps.length) return null;
  // ข้อความของขนส่งบางครั้งมีเบอร์พนักงานส่งของ
  const plain = (text) => String(text ?? '').replace(/\+?\d[\d\s-]{7,}\d/g, '').replace(/\s+/g, ' ').trim();
  return {
    provider: String(courier?.shippingProvider ?? '').replace(/^[^:：]*[:：]\s*/, '').trim().slice(0, 100),
    number: String(courier?.trackingNumber ?? '').trim().slice(0, 100),
    status: String(steps.filter((step) => step.isActive).at(-1)?.statusName ?? '').trim().slice(0, 100),
    event: latest ? plain(latest.title).slice(0, 200) : '',
    event_at: latest ? String(latest.updatedAt ?? '').trim().slice(0, 40) : '',
    delivered: status.toLowerCase() === 'delivered',
  };
}

// ---------------------------------------------------------------- ขั้นตอน

export function createTrackJob({ walker }) {
  return async function track(job, { leaseMs }) {
    const orderNo = String(job?.order_no ?? '');
    if (!/^\d{8,25}$/.test(orderNo)) throw new JobError('parse', 'งานเช็กพัสดุไม่มีเลขคำสั่งซื้อที่ถูกต้อง');

    const web = walker(Date.now() + leaseMs - 20_000);
    try {
      await web.open(ORDER_URL + orderNo);
      const order = await web.until(pageOrder, [orderNo], ({ items }) => items.length > 0,
        new JobError('timeout', 'เปิดคำสั่งซื้อนี้ในบัญชี Lazada ของเครื่องไม่ได้ กรุณาตรวจเลขคำสั่งซื้อ'), 25_000);

      const urls = [...new Set(order.links.map(parcelUrl).filter(Boolean))].slice(0, MAX_PARCELS);
      const parcels = [];
      for (const url of urls) {
        await web.open(url);
        parcels.push(await web.until(pageParcel, [], () => true, new JobError('timeout', 'เปิดหน้าติดตามพัสดุของ Lazada ไม่ทันเวลา')));
      }
      return { items: order.items, parcels };
    } finally {
      await clearWorkerTab();
    }
  };
}
