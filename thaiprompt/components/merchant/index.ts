/**
 * คอมโพเนนต์โหมดคนขาย (ร้านตลาดไทยพร้อม / สลับร้าน)
 *
 * import { MerchantModeSwitch, PresenceCard, OpenShopSheet, FmOrderCard, OptionGroupsEditor } from '@/components/merchant';
 */

export { MerchantModeSwitch } from './MerchantModeSwitch';
export type { MerchantMode, MerchantModeSwitchProps } from './MerchantModeSwitch';

export { PresenceCard } from './PresenceCard';
export type { PresenceCardProps } from './PresenceCard';

export { OpenShopSheet } from './OpenShopSheet';
export type { OpenShopSheetProps } from './OpenShopSheet';

export { FmOrderCard } from './FmOrderCard';
export type { FmOrderCardProps } from './FmOrderCard';

export {
  OptionGroupsEditor,
  toDraft,
  fromDraft,
  newDraftGroup,
  newDraftOption,
  parsePrice,
} from './OptionGroupsEditor';
export type { DraftGroup, DraftOption, OptionGroupsEditorProps } from './OptionGroupsEditor';

export { ShopStatusCard } from './ShopStatusCard';
export { SHOP_KYC_PATH, shopStatusInfo } from './shopStatus';
export type { ShopStatusInfo, ShopStatusSource } from './shopStatus';

export { useShopLocationConsent, hasShopLocationConsent } from './useShopLocationConsent';

export { IconTile, HeroCard, NoticeBanner } from './MerchantUi';
export type { IconTileProps, IconTileTone, HeroCardProps, NoticeBannerProps } from './MerchantUi';

export { GpStateNote } from './GpStateNote';
export type { GpStateNoteProps } from './GpStateNote';

export * from './fmHelpers';

export { RiderBoostSheet } from './RiderBoostSheet';
export type { RiderBoostChoice, RiderBoostSheetProps } from './RiderBoostSheet';
export { RiderPickerSection } from './RiderPickerSection';
export type { RiderPickValue, RiderPickerSectionProps } from './RiderPickerSection';
