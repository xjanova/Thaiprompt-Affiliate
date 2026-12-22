{{-- ฟอร์มห้องพัก ใช้ร่วมกันระหว่างหน้าเพิ่มและแก้ไข ($roomType เป็น null ตอนเพิ่ม) --}}
<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="name">ชื่อห้องพัก <span class="req">*</span></label>
                    <input type="text" id="name" name="name" class="tr-input" value="{{ old('name', $roomType->name ?? '') }}" required @error('name') aria-invalid="true" @enderror>
                    <p class="tr-help">เช่น: Superior Room, Deluxe Suite, Family Room</p>
                    @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="size_sqm">ขนาดห้อง (ตร.ม.) <span class="req">*</span></label>
                    <input type="number" id="size_sqm" name="size_sqm" class="tr-input" value="{{ old('size_sqm', $roomType->size_sqm ?? '') }}" step="0.01" required @error('size_sqm') aria-invalid="true" @enderror>
                    @error('size_sqm')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label" for="description">รายละเอียดห้องพัก <span class="req">*</span></label>
                    <textarea id="description" name="description" rows="5" class="tr-textarea" required @error('description') aria-invalid="true" @enderror>{{ old('description', $roomType->description ?? '') }}</textarea>
                    @error('description')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="view_type">วิวจากห้อง</label>
                    <select id="view_type" name="view_type" class="tr-select">
                        <option value="">-- เลือกวิว --</option>
                        @foreach(['city' => 'City View (วิวเมือง)', 'sea' => 'Sea View (วิวทะเล)', 'mountain' => 'Mountain View (วิวภูเขา)', 'garden' => 'Garden View (วิวสวน)', 'pool' => 'Pool View (วิวสระน้ำ)', 'none' => 'ไม่มีวิว'] as $value => $text)
                            <option value="{{ $value }}" @selected(old('view_type', $roomType->view_type ?? '') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="smoking_policy">นโยบายการสูบบุหรี่ <span class="req">*</span></label>
                    <select id="smoking_policy" name="smoking_policy" class="tr-select" required>
                        @foreach(['non_smoking' => 'ห้องปลอดบุหรี่', 'smoking' => 'สูบบุหรี่ได้', 'both' => 'มีทั้งสองแบบ'] as $value => $text)
                            <option value="{{ $value }}" @selected(old('smoking_policy', $roomType->smoking_policy ?? 'non_smoking') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="จำนวนผู้เข้าพักและเตียง" icon="fa-users">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="tr-label" for="max_adults">ผู้ใหญ่สูงสุด <span class="req">*</span></label>
                    <input type="number" id="max_adults" name="max_adults" class="tr-input" value="{{ old('max_adults', $roomType->max_adults ?? 2) }}" min="1" required @error('max_adults') aria-invalid="true" @enderror>
                    @error('max_adults')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="max_children">เด็กสูงสุด</label>
                    <input type="number" id="max_children" name="max_children" class="tr-input" value="{{ old('max_children', $roomType->max_children ?? 0) }}" min="0" @error('max_children') aria-invalid="true" @enderror>
                    @error('max_children')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="max_occupancy">เข้าพักรวมสูงสุด <span class="req">*</span></label>
                    <input type="number" id="max_occupancy" name="max_occupancy" class="tr-input" value="{{ old('max_occupancy', $roomType->max_occupancy ?? 2) }}" min="1" required @error('max_occupancy') aria-invalid="true" @enderror>
                    @error('max_occupancy')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="total_rooms">จำนวนห้องทั้งหมด <span class="req">*</span></label>
                    <input type="number" id="total_rooms" name="total_rooms" class="tr-input" value="{{ old('total_rooms', $roomType->total_rooms ?? 1) }}" min="1" required @error('total_rooms') aria-invalid="true" @enderror>
                    @error('total_rooms')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <fieldset class="mt-4 m-0 p-0 border-0">
                <legend class="tr-label">ประเภทเตียง</legend>
                <template x-for="(bed, i) in beds" :key="i">
                    <div class="flex gap-2 mb-2">
                        <select class="tr-select flex-1" :name="`bed_types[${i}][type]`" x-model="bed.type" :aria-label="`ประเภทเตียงแถว ${i + 1}`">
                            <option value="">-- เลือกประเภทเตียง --</option>
                            <option value="Single">Single Bed (เตียงเดี่ยว)</option>
                            <option value="Twin">Twin Beds (เตียงคู่แยก)</option>
                            <option value="Double">Double Bed (เตียงคู่)</option>
                            <option value="Queen">Queen Bed (เตียงควีน)</option>
                            <option value="King">King Bed (เตียงคิง)</option>
                        </select>
                        <input type="number" min="1" max="20" class="tr-input w-24" :name="`bed_types[${i}][count]`" x-model="bed.count" aria-label="จำนวนเตียง">
                        <button type="button" class="tr-btn" @click="beds.splice(i, 1)" aria-label="ลบแถวเตียง"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                </template>
                <button type="button" class="tr-btn tr-btn-sm" @click="beds.push({ type: '', count: 1 })"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเตียง</button>
            </fieldset>
        </x-royal.card>

        <x-royal.card title="ราคา" icon="fa-tag">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="base_price">ราคาพื้นฐาน (บาท/คืน) <span class="req">*</span></label>
                    <input type="number" id="base_price" name="base_price" class="tr-input" value="{{ old('base_price', $roomType->base_price ?? '') }}" step="0.01" min="0" required @error('base_price') aria-invalid="true" @enderror>
                    @error('base_price')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="weekend_price">ราคาวันหยุด (บาท/คืน)</label>
                    <input type="number" id="weekend_price" name="weekend_price" class="tr-input" value="{{ old('weekend_price', $roomType->weekend_price ?? '') }}" step="0.01" min="0" @error('weekend_price') aria-invalid="true" @enderror>
                    <p class="tr-help">ราคาสำหรับวันเสาร์-อาทิตย์ (ถ้าไม่ระบุจะใช้ราคาพื้นฐาน)</p>
                    @error('weekend_price')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <x-hotel-price-preview :hotel="$hotel" input="base_price" />
        </x-royal.card>

        <x-royal.card title="สิ่งอำนวยความสะดวก" icon="fa-bell-concierge">
            @php
                $amenityOptions = ['Free WiFi' => 'Free WiFi', 'Air Conditioning' => 'เครื่องปรับอากาศ', 'TV' => 'ทีวี', 'Minibar' => 'มินิบาร์', 'Safe' => 'ตู้เซฟ', 'Balcony' => 'ระเบียง', 'Bathtub' => 'อ่างอาบน้ำ', 'Desk' => 'โต๊ะทำงาน', 'Coffee Maker' => 'เครื่องชงกาแฟ', 'Hairdryer' => 'ไดร์เป่าผม', 'Shower' => 'ฝักบัว', 'Telephone' => 'โทรศัพท์'];
                $checkedAmenities = old('_token') ? old('amenities', []) : ($roomType->amenities ?? []);
                // รายการเดิมที่ไม่อยู่ในตัวเลือกมาตรฐาน ต้องคงไว้ ไม่ให้หายตอนบันทึก
                foreach ($checkedAmenities as $extra) {
                    $amenityOptions[$extra] ??= $extra;
                }
            @endphp
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
                @foreach($amenityOptions as $value => $text)
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" name="amenities[]" value="{{ $value }}" class="tr-check" @checked(in_array($value, $checkedAmenities))>
                        <span>{{ $text }}</span>
                    </label>
                @endforeach
            </div>
        </x-royal.card>
    </div>

    <div class="grid gap-5 min-w-0">
        <x-royal.card title="รูปภาพ" icon="fa-images">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="main_image">รูปหลัก</label>
                    @if($roomType?->main_image)
                        <img src="{{ $roomType->main_image_url }}" alt="รูปหลักปัจจุบัน" class="w-full rounded-lg mb-3" x-show="!mainImagePreview">
                    @endif
                    <img :src="mainImagePreview" alt="ตัวอย่างรูปหลัก" class="w-full rounded-lg mb-3" x-show="mainImagePreview" x-cloak>
                    <input type="file" id="main_image" name="main_image" accept="image/*" class="tr-input" @change="previewMainImage($event)">
                    @error('main_image')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="gallery_images">รูปแกลเลอรี่ (หลายรูป)</label>
                    @if($roomType?->gallery_images)
                        <div class="grid grid-cols-3 gap-2 mb-3">
                            @foreach($roomType->gallery_images as $image)
                                <img src="{{ Storage::url($image) }}" alt="รูปในแกลเลอรี่" loading="lazy" class="w-full h-20 object-cover rounded-md">
                            @endforeach
                        </div>
                    @endif
                    <input type="file" id="gallery_images" name="gallery_images[]" accept="image/*" multiple class="tr-input" @change="previewGallery($event)">
                    @error('gallery_images')<p class="tr-error">{{ $message }}</p>@enderror
                    <p class="tr-help">สามารถเลือกหลายรูปพร้อมกันได้</p>
                    <div class="grid grid-cols-3 gap-2" x-show="galleryPreviews.length > 0" x-cloak>
                        <template x-for="(preview, index) in galleryPreviews" :key="index">
                            <img :src="preview" alt="ตัวอย่างรูปที่เลือก" class="w-full h-20 object-cover rounded-md">
                        </template>
                    </div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งค่า" icon="fa-gear">
            <div class="grid gap-4">
                <label class="flex items-start justify-between gap-3 cursor-pointer">
                    <span><b class="block">เปิดใช้งาน</b><span class="tr-hint">ห้องพักนี้จะแสดงให้ลูกค้าเห็นและสามารถจองได้</span></span>
                    <span><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" id="is_active" class="tr-switch" @checked(old('is_active', $roomType->is_active ?? true))></span>
                </label>
                <label class="flex items-start justify-between gap-3 cursor-pointer">
                    <span><b class="block">แนะนำพิเศษ</b><span class="tr-hint">แสดงห้องนี้ในส่วนแนะนำ</span></span>
                    <span><input type="hidden" name="is_popular" value="0"><input type="checkbox" name="is_popular" value="1" id="is_popular" class="tr-switch" @checked(old('is_popular', $roomType->is_popular ?? false))></span>
                </label>
            </div>
        </x-royal.card>

        <div class="grid gap-3">
            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $roomType ? 'บันทึกการแก้ไข' : 'บันทึกห้องพัก' }}</button>
            <a href="{{ route('admin.hotels.rooms.index', $hotel->id) }}" class="tr-btn tr-btn-block">ยกเลิก</a>
        </div>
    </div>
</div>

@push('scripts')
@php
    $bedRows = collect(old('bed_types', $roomType->bed_types ?? []))
        ->map(fn ($bed) => is_array($bed) ? ['type' => ucfirst($bed['type'] ?? ''), 'count' => $bed['count'] ?? 1] : ['type' => ucfirst((string) $bed), 'count' => 1])
        ->values()->all();
@endphp
<script>
function roomForm() {
    return {
        beds: @js($bedRows ?: [['type' => '', 'count' => 1]]),
        mainImagePreview: null,
        galleryPreviews: [],
        previewMainImage(event) {
            const file = event.target.files[0];
            if (!file) { this.mainImagePreview = null; return; }
            const reader = new FileReader();
            reader.onload = (e) => { this.mainImagePreview = e.target.result; };
            reader.readAsDataURL(file);
        },
        previewGallery(event) {
            this.galleryPreviews = [];
            Array.from(event.target.files).forEach(file => {
                const reader = new FileReader();
                reader.onload = (e) => { this.galleryPreviews.push(e.target.result); };
                reader.readAsDataURL(file);
            });
        }
    };
}
</script>
@endpush
