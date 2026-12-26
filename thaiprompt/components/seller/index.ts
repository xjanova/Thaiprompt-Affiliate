/**
 * คอมโพเนนต์หลังร้านในแอป (สมัครเปิดร้าน / จัดการสินค้า / ตั้งค่าร้าน)
 *
 * import { SellerGateNotice, ProductListSkeleton, FormSkeleton, ToggleRow, FormCard, ErrorNote, pickImages } from '@/components/seller';
 */

export {
  ErrorNote,
  FormCard,
  FormSkeleton,
  ProductListSkeleton,
  SellerGateNotice,
  Skeleton,
  ToggleRow,
  isGateFailure,
} from './SellerKit';
export type { SellerGateNoticeProps, ToggleRowProps } from './SellerKit';

export { choosePhotoSource, pickImages } from './pickImages';
export type { PhotoSource, PickedImages } from './pickImages';

export { parseMoney, parseInteger, formatInputNumber } from './formNumbers';

export { stockChangedText, stockChangedTo, withExpectedStock } from './stockEdit';

export { deliveryMethodInfo } from './deliveryMethod';
export type { DeliveryMethodInfo } from './deliveryMethod';

export { DAY_LABELS, OpeningHoursEditor } from './OpeningHoursEditor';
export type { OpeningHoursEditorProps } from './OpeningHoursEditor';
export { hoursForSave, serializeHours } from './openingHours';

export { ProductImageStrip } from './ProductImageStrip';
export type { ProductImageStripProps, StripImage } from './ProductImageStrip';

export { ProductOptionsEditor } from './ProductOptionsEditor';
export type { ProductOptionsEditorProps } from './ProductOptionsEditor';

export {
  emptyOptions,
  isRemovingOptions,
  optionsFromApi,
  optionsPayload,
  optionsToJson,
  optionsTotalStock,
  rebaseOptionStock,
  validateOptions,
} from './productOptions';
export type { ApiOptionsState, OptionsPayload, OptionsState } from './productOptions';

export {
  EMPTY_PRODUCT_FORM,
  productFormFrom,
  productInputFrom,
  serializeProductForm,
  validateProductForm,
} from './productForm';
export type { ProductFormErrors, ProductFormState, ProductTextKey } from './productForm';
