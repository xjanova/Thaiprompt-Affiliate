{{-- ฟอร์มโรงแรม ใช้ร่วมกันระหว่างหน้าเพิ่มและแก้ไข ($hotel เป็น null ตอนเพิ่ม) --}}
<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        <x-royal.card title="ข้อมูลพื้นฐานของโรงแรม" icon="fa-circle-info">
            <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="h-name">ชื่อโรงแรม <span class="req">*</span></label>
                        <input type="text" id="h-name" name="name" class="tr-input" value="{{ old('name', $hotel->name ?? '') }}" placeholder="เช่น Grand Palace Hotel Bangkok" required @error('name') aria-invalid="true" @enderror>
                        <p class="tr-help">ชื่อที่จะแสดงบนเว็บไซต์และผลการค้นหา</p>
                        @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-slug">Slug (URL)</label>
                        <input type="text" id="h-slug" name="slug" class="tr-input" value="{{ old('slug', $hotel->slug ?? '') }}" placeholder="สร้างอัตโนมัติจากชื่อโรงแรม" @error('slug') aria-invalid="true" @enderror>
                        <p class="tr-help">{{ $hotel ? 'URL ปัจจุบัน: '.$hotel->slug : 'ปล่อยว่างเพื่อสร้างอัตโนมัติจากชื่อโรงแรม' }}</p>
                        @error('slug')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-type">ประเภท <span class="req">*</span></label>
                        <select id="h-type" name="type" class="tr-select" required>
                            @foreach(['hotel' => 'โรงแรม', 'resort' => 'รีสอร์ท', 'hostel' => 'โฮสเทล', 'apartment' => 'อพาร์ทเมนท์', 'villa' => 'วิลล่า', 'guesthouse' => 'เกสต์เฮาส์'] as $value => $text)
                                <option value="{{ $value }}" @selected(old('type', $hotel->type ?? '') === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="h-star_rating">ระดับดาว</label>
                        <select id="h-star_rating" name="star_rating" class="tr-select">
                            <option value="">ไม่ระบุ</option>
                            @for($i = 1; $i <= 5; $i++)
                                <option value="{{ $i }}" @selected(old('star_rating', $hotel->star_rating ?? '') == $i)>{{ $i }} ดาว</option>
                            @endfor
                        </select>
                    </div>
                <div class="md:col-span-2 grid gap-4">
                    <div>
                        <label class="tr-label" for="h-short_description">คำอธิบายแบบย่อ</label>
                        <textarea id="h-short_description" name="short_description" rows="2" class="tr-textarea" placeholder="สรุปสั้นๆ เกี่ยวกับโรงแรม (1-2 ประโยค)">{{ old('short_description', $hotel->short_description ?? '') }}</textarea>
                        <p class="tr-help">แสดงในรายการค้นหาและการ์ดแสดงโรงแรม</p>
                        @error('short_description')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-description">คำอธิบายแบบเต็ม</label>
                        <textarea id="h-description" name="description" rows="6" class="tr-textarea" placeholder="รายละเอียดเกี่ยวกับโรงแรม สิ่งอำนวยความสะดวก และบริการต่างๆ">{{ old('description', $hotel->description ?? '') }}</textarea>
                        <p class="tr-help">รายละเอียดแบบเต็มที่แสดงในหน้าข้อมูลโรงแรม</p>
                        @error('description')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ที่ตั้งและแผนที่" icon="fa-location-dot">
            <div class="grid gap-4">
                    <div>
                        <label class="tr-label" for="h-address">ที่อยู่ <span class="req">*</span></label>
                        <input type="text" id="h-address" name="address" class="tr-input" value="{{ old('address', $hotel->address ?? '') }}" placeholder="เช่น 123 ถนนสุขุมวิท" required @error('address') aria-invalid="true" @enderror>
                        <p class="tr-help">ที่อยู่ตามถนน เลขที่อาคาร</p>
                        @error('address')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    {{-- ระบบเลือกที่อยู่อัจฉริยะ พร้อมเลือกประเทศ (ถ้าไม่ใช่ไทย → กรอกมือ) --}}
                    <x-thai-address-picker
                        province-field="state"
                        district-field="city"
                        sub-district-field=""
                        postal-code-field="postal_code"
                        country-field="country"
                        :province-value="old('state', $hotel->state ?? '')"
                        :district-value="old('city', $hotel->city ?? '')"
                        :sub-district-value="''"
                        :postal-code-value="old('postal_code', $hotel->postal_code ?? '')"
                        :country-value="old('country', $hotel->country ?? 'TH')"
                        :show-sub-district="false"
                    />
                    <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="h-latitude">ละติจูด (ไม่บังคับ)</label>
                        <input type="number" id="h-latitude" name="latitude" class="tr-input" value="{{ old('latitude', $hotel->latitude ?? '') }}" placeholder="13.7563" step="0.000001" @error('latitude') aria-invalid="true" @enderror>
                        <p class="tr-help">สำหรับแสดงตำแหน่งบนแผนที่</p>
                        @error('latitude')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-longitude">ลองจิจูด (ไม่บังคับ)</label>
                        <input type="number" id="h-longitude" name="longitude" class="tr-input" value="{{ old('longitude', $hotel->longitude ?? '') }}" placeholder="100.5018" step="0.000001" @error('longitude') aria-invalid="true" @enderror>
                        <p class="tr-help">สำหรับแสดงตำแหน่งบนแผนที่</p>
                        @error('longitude')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ข้อมูลติดต่อ" icon="fa-phone">
            <div class="grid md:grid-cols-3 gap-4">
                    <div>
                        <label class="tr-label" for="h-phone">เบอร์โทรศัพท์</label>
                        <input type="text" id="h-phone" name="phone" class="tr-input" value="{{ old('phone', $hotel->phone ?? '') }}" placeholder="02-123-4567" @error('phone') aria-invalid="true" @enderror>
                        @error('phone')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-email">อีเมล</label>
                        <input type="email" id="h-email" name="email" class="tr-input" value="{{ old('email', $hotel->email ?? '') }}" placeholder="info@hotel.com" @error('email') aria-invalid="true" @enderror>
                        @error('email')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-website">เว็บไซต์</label>
                        <input type="url" id="h-website" name="website" class="tr-input" value="{{ old('website', $hotel->website ?? '') }}" placeholder="https://hotel.com" @error('website') aria-invalid="true" @enderror>
                        @error('website')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
            </div>
        </x-royal.card>

        <x-royal.card title="นโยบายและกฎระเบียบ" icon="fa-file-contract">
            <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="h-check_in_time">เวลาเช็คอิน</label>
                        <input type="time" id="h-check_in_time" name="check_in_time" class="tr-input" value="{{ old('check_in_time', $hotel?->check_in_time?->format('H:i') ?? '14:00') }}" @error('check_in_time') aria-invalid="true" @enderror>
                        @error('check_in_time')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-check_out_time">เวลาเช็คเอาท์</label>
                        <input type="time" id="h-check_out_time" name="check_out_time" class="tr-input" value="{{ old('check_out_time', $hotel?->check_out_time?->format('H:i') ?? '12:00') }}" @error('check_out_time') aria-invalid="true" @enderror>
                        @error('check_out_time')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                <div class="md:col-span-2 grid lg:grid-cols-3 gap-4">
                    <div>
                        <label class="tr-label" for="h-cancellation_policy">นโยบายการยกเลิก</label>
                        <textarea id="h-cancellation_policy" name="cancellation_policy" rows="4" class="tr-textarea" placeholder="เช่น ยกเลิกฟรีก่อน 24 ชั่วโมง, หลังจากนั้นคิด 1 คืน">{{ old('cancellation_policy', $hotel->cancellation_policy ?? '') }}</textarea>
                        <p class="tr-help">เงื่อนไขการยกเลิกการจอง</p>
                        @error('cancellation_policy')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-house_rules">กฎระเบียบของที่พัก</label>
                        <textarea id="h-house_rules" name="house_rules" rows="4" class="tr-textarea" placeholder="เช่น ห้ามสูบบุหรี่, ห้ามนำสัตว์เลี้ยง, เงียบหลัง 22:00 น.">{{ old('house_rules', $hotel->house_rules ?? '') }}</textarea>
                        <p class="tr-help">กฎและข้อบังคับที่ผู้เข้าพักต้องปฏิบัติตาม</p>
                        @error('house_rules')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="h-payment_policy">นโยบายการชำระเงิน</label>
                        <textarea id="h-payment_policy" name="payment_policy" rows="4" class="tr-textarea" placeholder="เช่น ชำระเต็มจำนวนเมื่อเช็คอิน, รับบัตรเครดิต, QR Code">{{ old('payment_policy', $hotel->payment_policy ?? '') }}</textarea>
                        <p class="tr-help">วิธีการและเงื่อนไขการชำระเงิน</p>
                        @error('payment_policy')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งค่า SEO" icon="fa-magnifying-glass">
            <p class="tr-help mt-0 mb-4">ข้อมูล SEO จะช่วยให้โรงแรมของคุณปรากฏในผลการค้นหาของ Google และ Search Engine อื่นๆ</p>
            <div class="grid gap-4">
                    <div>
                        <label class="tr-label" for="h-meta_title">Meta Title</label>
                        <input type="text" id="h-meta_title" name="meta_title" x-model="metaTitle" maxlength="60" class="tr-input" placeholder="เช่น Grand Palace Hotel Bangkok - โรงแรมหรู 5 ดาว ใจกลางกรุงเทพฯ">
                        <p class="tr-help"><span x-text="metaTitle.length"></span>/60 ตัวอักษร - ชื่อที่แสดงในผลการค้นหา</p>
                    </div>
                    <div>
                        <label class="tr-label" for="h-meta_description">Meta Description</label>
                        <textarea id="h-meta_description" name="meta_description" x-model="metaDescription" rows="3" maxlength="160" class="tr-textarea" placeholder="คำอธิบายย่อเกี่ยวกับโรงแรม เพื่อดึงดูดผู้เข้าชมจากผลการค้นหา"></textarea>
                        <p class="tr-help"><span x-text="metaDescription.length"></span>/160 ตัวอักษร - คำอธิบายที่แสดงในผลการค้นหา</p>
                    </div>
                    <div>
                        <label class="tr-label" for="h-meta_keywords">Meta Keywords</label>
                        <input type="text" id="h-meta_keywords" name="meta_keywords" class="tr-input" value="{{ old('meta_keywords', $hotel->meta_keywords ?? '') }}" placeholder="เช่น โรงแรม, กรุงเทพ, ที่พัก, 5 ดาว (คั่นด้วยจุลภาค)" @error('meta_keywords') aria-invalid="true" @enderror>
                        <p class="tr-help">คำสำคัญที่เกี่ยวข้องกับโรงแรม คั่นด้วยจุลภาค (,)</p>
                        @error('meta_keywords')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
            </div>
        </x-royal.card>
    </div>

    <div class="grid gap-5 min-w-0">
        <x-royal.card title="รูปภาพและสื่อ" icon="fa-images">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="h-main_image">รูปหลัก</label>
                    @if($hotel?->main_image)
                        <img src="{{ $hotel->main_image_url }}" alt="รูปหลักปัจจุบัน" class="w-full rounded-lg mb-3" x-show="!imagePreview">
                    @endif
                    <img :src="imagePreview" alt="ตัวอย่างรูปที่เลือก" class="w-full rounded-lg mb-3" x-show="imagePreview" x-cloak>
                    <input type="file" id="h-main_image" name="main_image" accept="image/*" class="tr-input" @change="previewImage($event)">
                    <p class="tr-help">ขนาดแนะนำ: 1200x800px (JPG, PNG)</p>
                    @error('main_image')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="h-gallery">{{ $hotel ? 'เพิ่มรูปในแกลเลอรี่' : 'แกลเลอรี่' }}</label>
                    <input type="file" id="h-gallery" name="gallery_images[]" accept="image/*" multiple class="tr-input">
                    <p class="tr-help">เลือกหลายรูปพร้อมกัน (Ctrl+Click)</p>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="สิ่งอำนวยความสะดวก" icon="fa-bell-concierge">
            @php($checkedFacilities = old('facilities', $hotel ? $hotel->facilities->pluck('id')->all() : []))
            <div class="max-h-96 overflow-y-auto grid sm:grid-cols-2 xl:grid-cols-1 gap-2 pr-1">
                @forelse($facilities as $facility)
                    <label class="flex items-center gap-3 cursor-pointer py-1">
                        <input type="checkbox" name="facilities[]" value="{{ $facility->id }}" class="tr-check" @checked(in_array($facility->id, $checkedFacilities))>
                        <span>{{ $facility->name }}</span>
                    </label>
                @empty
                    <p class="tr-hint">ยังไม่มีรายการสิ่งอำนวยความสะดวก</p>
                @endforelse
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งค่า" icon="fa-gear">
            <div class="grid gap-4">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="tr-check mt-1" @checked(old('is_active', $hotel->is_active ?? true))>
                    <span><b class="block">เปิดใช้งาน</b><span class="tr-hint">เปิดให้ผู้ใช้สามารถจองได้</span></span>
                </label>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="hidden" name="is_featured" value="0">
                    <input type="checkbox" name="is_featured" value="1" class="tr-check mt-1" @checked(old('is_featured', $hotel->is_featured ?? false))>
                    <span><b class="block">โรงแรมแนะนำ</b><span class="tr-hint">แสดงในหน้าแรกและรายการแนะนำ</span></span>
                </label>
                <div>
                    <label class="tr-label" for="h-owner_id">เจ้าของโรงแรม</label>
                    <select id="h-owner_id" name="owner_id" class="tr-select">
                        <option value="">-- ไม่ระบุ --</option>
                        @foreach($owners as $owner)
                            <option value="{{ $owner->id }}" @selected(old('owner_id', $hotel->owner_id ?? '') == $owner->id)>{{ $owner->name }}</option>
                        @endforeach
                    </select>
                    <p class="tr-help">เจ้าของหรือผู้จัดการโรงแรม</p>
                </div>
                    <div>
                        <label class="tr-label" for="h-commission_rate">Commission Rate (%)</label>
                        <input type="number" id="h-commission_rate" name="commission_rate" class="tr-input" value="{{ old('commission_rate', $hotel->commission_rate ?? 0) }}" step="0.01" min="0" max="100" @error('commission_rate') aria-invalid="true" @enderror>
                        <p class="tr-help">ค่าคอมมิชชั่นสำหรับ Affiliate (0-100%)</p>
                        @error('commission_rate')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                {{-- GP ของโรงแรม = ส่วนที่บวกบนราคาห้องให้อัตโนมัติ (ไม่มีค่าบริการแยก) --}}
                    <div>
                        <label class="tr-label" for="h-gp_rate">อัตรา GP แพลตฟอร์ม (%)</label>
                        <input type="number" id="h-gp_rate" name="gp_rate" class="tr-input" value="{{ old('gp_rate', $hotel->gp_rate ?? '') }}" placeholder="ว่าง = อัตรามาตรฐาน" step="0.01" min="0" max="100" @error('gp_rate') aria-invalid="true" @enderror>
                        <p class="tr-help">แพลตฟอร์มบวก GP บนราคาห้องให้อัตโนมัติ แขกเห็นแค่ราคาห้อง + VAT · โรงแรมได้ราคาห้องเต็ม · ไม่มีค่าบริการแยก</p>
                        @error('gp_rate')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
            </div>
        </x-royal.card>

        <div class="grid gap-3">
            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $hotel ? 'บันทึกการแก้ไข' : 'บันทึกโรงแรม' }}</button>
            <a href="{{ $hotel ? route('admin.hotels.show', $hotel->id) : route('admin.hotels.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
        </div>
    </div>
</div>

@push('scripts')
<script>
function hotelForm() {
    return {
        metaTitle: @js((string) old('meta_title', $hotel->meta_title ?? '')),
        metaDescription: @js((string) old('meta_description', $hotel->meta_description ?? '')),
        imagePreview: null,
        previewImage(event) {
            const file = event.target.files[0];
            if (!file) { this.imagePreview = null; return; }
            const reader = new FileReader();
            reader.onload = (e) => { this.imagePreview = e.target.result; };
            reader.readAsDataURL(file);
        }
    }
}
</script>
@endpush
