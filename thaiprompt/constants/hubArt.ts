/**
 * ภาพการ์ด "วันนี้ต้องการอะไร?" บนหน้าแรก — แผนที่เดียว เปลี่ยนรูปที่นี่ที่เดียว
 *
 * วิธีเปลี่ยนเป็นภาพชุดใหม่: วางไฟล์ไว้ที่ assets/images/hub/ (food.png, shop.png, market.png, service.png)
 * แล้วแก้ require() ของแต่ละ key ด้านล่างให้ชี้ไฟล์ใหม่ เช่น
 *   food: require('@/assets/images/hub/food.png'),
 * (require ของ Metro ต้องมีไฟล์อยู่จริงตอน build จึงยังใช้ภาพเดิมของแอปไว้ก่อน)
 */

import type { ImageSourcePropType } from 'react-native';

export type HubArtKey = 'food' | 'shop' | 'market' | 'service' | 'provider' | 'openShop';

// 2026-11-21: shop / service / provider เปลี่ยนจากป้ายนีออนเดิม เป็นภาพ 3D ชุดแบรนด์ (ChatGPT, พื้นโปร่ง)
export const HUB_ART: Record<HubArtKey, ImageSourcePropType> = {
  food: require('@/assets/images/taladsod/krapao-hero.webp'),
  shop: require('@/assets/images/hub/shop.webp'),
  market: require('@/assets/images/brand/icons/basket.webp'),
  service: require('@/assets/images/hub/service.webp'),
  provider: require('@/assets/images/hub/provider.webp'),
  openShop: require('@/assets/images/brand/icons/store.webp'),
};
