{{-- ฟอร์มโปรโมชั่น ใช้ร่วมกันระหว่างหน้าสร้างและแก้ไข ($offer เป็น null ตอนสร้าง) --}}
<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <div class="grid md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="tr-label" for="hotel_id">โรงแรม <span class="req">*</span></label>
                    <select id="hotel_id" name="hotel_id" class="tr-select" required x-model="hotelId" @change="selected = []">
                        <option value="">เลือกโรงแรม</option>
                        @foreach($hotels as $hotel)
                            <option value="{{ $hotel->id }}">{{ $hotel->name }}</option>
                        @endforeach
                    </select>
                    @error('hotel_id')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="name">ชื่อโปรโมชั่น <span class="req">*</span></label>
                    <input type="text" id="name" name="name" class="tr-input" value="{{ old('name', $offer->name ?? '') }}" placeholder="เช่น ลดพิเศษวันหยุดยาว" required @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="code">โค้ดส่วนลด <span class="req">*</span></label>
                    <input type="text" id="code" name="code" class="tr-input" value="{{ old('code', $offer->code ?? '') }}" placeholder="เช่น SUMMER2024" @input="$event.target.value = $event.target.value.toUpperCase().replace(/\s/g, '')" required @error('code') aria-invalid="true" @enderror>
                    <p class="tr-help">ตัวพิมพ์ใหญ่, ไม่มีช่องว่าง</p>
                    @error('code')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label" for="description">คำอธิบาย</label>
                    <textarea id="description" name="description" rows="3" class="tr-textarea" placeholder="อธิบายรายละเอียดโปรโมชั่น...">{{ old('description', $offer->description ?? '') }}</textarea>
                    @error('description')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งค่าส่วนลด" icon="fa-percent">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="discount_type">ประเภทส่วนลด <span class="req">*</span></label>
                    <select id="discount_type" name="discount_type" class="tr-select" required x-model="discountType">
                        <option value="percentage">เปอร์เซ็นต์ (%)</option>
                        <option value="fixed">จำนวนเงินคงที่ (฿)</option>
                        <option value="free_night">ฟรีจำนวนคืน</option>
                    </select>
                    @error('discount_type')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div x-show="discountType !== 'free_night'">
                    <label class="tr-label" for="discount_value">มูลค่าส่วนลด <span class="req">*</span></label>
                    <input type="number" id="discount_value" name="discount_value" class="tr-input tr-num" value="{{ old('discount_value', $offer->discount_value ?? '') }}" step="0.01" min="0" placeholder="เช่น 20" :required="discountType !== 'free_night'">
                    @error('discount_value')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div x-show="discountType === 'free_night'" x-cloak>
                    <label class="tr-label" for="free_nights">จำนวนคืนฟรี <span class="req">*</span></label>
                    <input type="number" id="free_nights" name="free_nights" class="tr-input tr-num" value="{{ old('free_nights', $offer->free_nights ?? '') }}" min="1" placeholder="เช่น 1" :required="discountType === 'free_night'" :disabled="discountType !== 'free_night'">
                    @error('free_nights')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="min_nights">จำนวนคืนขั้นต่ำ</label>
                    <input type="number" id="min_nights" name="min_nights" class="tr-input" value="{{ old('min_nights', $offer->min_nights ?? '') }}" min="1" placeholder="เช่น 2" @error('min_nights') aria-invalid="true" @enderror>
                    <p class="tr-help">จำนวนคืนขั้นต่ำที่ต้องจองเพื่อใช้โปรโมชั่น</p>
                    @error('min_nights')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="min_amount">ยอดขั้นต่ำ (฿)</label>
                    <input type="number" id="min_amount" name="min_amount" class="tr-input" value="{{ old('min_amount', $offer->min_amount ?? '') }}" step="0.01" min="0" placeholder="เช่น 5000" @error('min_amount') aria-invalid="true" @enderror>
                    <p class="tr-help">ยอดการจองขั้นต่ำเพื่อใช้โปรโมชั่น</p>
                    @error('min_amount')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ระยะเวลาและข้อจำกัด" icon="fa-calendar-days">
            <div class="grid md:grid-cols-3 gap-4">
                <div>
                    <label class="tr-label" for="valid_from">วันที่เริ่มต้น <span class="req">*</span></label>
                    <input type="date" id="valid_from" name="valid_from" class="tr-input" value="{{ old('valid_from', $offer?->valid_from?->format('Y-m-d')) }}" required @error('valid_from') aria-invalid="true" @enderror>
                    @error('valid_from')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="valid_until">วันที่สิ้นสุด <span class="req">*</span></label>
                    <input type="date" id="valid_until" name="valid_until" class="tr-input" value="{{ old('valid_until', $offer?->valid_until?->format('Y-m-d')) }}" required @error('valid_until') aria-invalid="true" @enderror>
                    @error('valid_until')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="max_usage">จำนวนครั้งที่ใช้ได้ทั้งหมด</label>
                    <input type="number" id="max_usage" name="max_usage" class="tr-input" value="{{ old('max_usage', $offer->max_usage ?? '') }}" min="1" placeholder="ไม่จำกัด" @error('max_usage') aria-invalid="true" @enderror>
                    <p class="tr-help">เว้นว่างหากไม่จำกัด</p>
                    @error('max_usage')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <fieldset class="md:col-span-3 m-0 p-0 border-0">
                    <legend class="tr-label">วันที่ใช้ได้</legend>
                    @php($checkedDays = old('applicable_days', $offer->applicable_days ?? []) ?: [])
                    <div class="flex flex-wrap gap-4">
                        @foreach(['monday' => 'จันทร์', 'tuesday' => 'อังคาร', 'wednesday' => 'พุธ', 'thursday' => 'พฤหัสบดี', 'friday' => 'ศุกร์', 'saturday' => 'เสาร์', 'sunday' => 'อาทิตย์'] as $key => $label)
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="applicable_days[]" value="{{ $key }}" class="tr-check" @checked(in_array($key, $checkedDays))>
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="tr-help">หากไม่เลือก จะใช้ได้ทุกวัน</p>
                </fieldset>
            </div>
        </x-royal.card>
    </div>

    <div class="grid gap-5 min-w-0">
        <x-royal.card title="สถานะ" icon="fa-toggle-on">
            <div class="grid gap-3">
                <label class="flex items-center justify-between gap-3 cursor-pointer">
                    <span>เปิดใช้งาน</span>
                    <input type="checkbox" id="is_active" name="is_active" value="1" class="tr-switch" @checked(old('_token') ? old('is_active') : ($offer->is_active ?? true))>
                </label>
                <label class="flex items-center justify-between gap-3 cursor-pointer">
                    <span>แนะนำพิเศษ</span>
                    <input type="checkbox" id="is_featured" name="is_featured" value="1" class="tr-switch" @checked(old('_token') ? old('is_featured') : ($offer->is_featured ?? false))>
                </label>
            </div>
        </x-royal.card>

        <x-royal.card title="รูปแบนเนอร์" icon="fa-image">
            @if($offer?->banner_image)
                <img src="{{ Storage::url($offer->banner_image) }}" alt="แบนเนอร์ปัจจุบัน" class="w-full rounded-lg mb-3" x-show="!bannerPreview">
            @endif
            <img :src="bannerPreview" alt="ตัวอย่างแบนเนอร์" class="w-full rounded-lg mb-3" x-show="bannerPreview" x-cloak>
            <label class="tr-sr" for="banner_image">รูปแบนเนอร์</label>
            <input type="file" id="banner_image" name="banner_image" accept="image/*" class="tr-input" @change="previewBanner($event)">
            <p class="tr-help">รองรับไฟล์ JPG, PNG (สูงสุด 5MB)</p>
            @error('banner_image')<p class="tr-error">{{ $message }}</p>@enderror
        </x-royal.card>

        <x-royal.card title="ห้องพักที่ใช้ได้" icon="fa-bed">
            <p class="tr-hint m-0" x-show="!hotelId">กรุณาเลือกโรงแรมก่อน</p>
            <p class="tr-hint m-0" x-show="hotelId && rooms.length === 0" x-cloak>ไม่มีห้องพัก</p>
            <div class="grid gap-2 max-h-80 overflow-y-auto">
                <template x-for="room in rooms" :key="room.id">
                    <label class="flex items-center gap-3 cursor-pointer py-1">
                        <input type="checkbox" name="room_type_ids[]" :value="String(room.id)" x-model="selected" class="tr-check">
                        <span x-text="room.name"></span>
                    </label>
                </template>
            </div>
            <p class="tr-help">หากไม่เลือก จะใช้ได้กับทุกห้อง</p>
        </x-royal.card>

        <div class="grid gap-3">
            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $offer ? 'บันทึกการแก้ไข' : 'บันทึกโปรโมชั่น' }}</button>
            <a href="{{ route('admin.hotels.special-offers.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
        </div>
    </div>
</div>

@push('scripts')
<script>
function offerForm() {
    const roomsByHotel = @js($roomsByHotel);
    return {
        hotelId: @js((string) old('hotel_id', $offer->hotel_id ?? '')),
        selected: @js(array_map('strval', (array) old('room_type_ids', $offer->room_type_ids ?? []))),
        discountType: @js(old('discount_type', $offer->discount_type ?? 'percentage')),
        bannerPreview: null,
        get rooms() { return roomsByHotel[this.hotelId] || []; },
        previewBanner(event) {
            const file = event.target.files[0];
            if (!file) { this.bannerPreview = null; return; }
            const reader = new FileReader();
            reader.onload = (e) => { this.bannerPreview = e.target.result; };
            reader.readAsDataURL(file);
        }
    };
}
</script>
@endpush
