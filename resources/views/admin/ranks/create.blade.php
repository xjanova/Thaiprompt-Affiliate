{{--
    สร้างยศใหม่ — ธีม V4 (2026-12-18 ยกจาก v3)
    ส่ง POST admin.ranks.store (RankController::store) · ชื่อช่องเหมือนเดิมทุกช่อง
    - สี: ช่องเลือกสี + ช่องพิมพ์รหัสสี (ช่องพิมพ์คือตัวที่ส่ง name="color")
    - ตัวอย่างป้ายยศเปลี่ยนตามที่กรอก · กันกดบันทึกซ้ำ · ส่งไม่ผ่านแล้วค่าที่กรอกยังอยู่ (old())
    คำศัพท์: "ยศ" = Rank (ไม่ใช่ "ระดับสมาชิก")
--}}
@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'สร้างยศใหม่')

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header title="สร้างยศใหม่" icon="fa-medal" class="!mb-0" sub="ตั้งชื่อ ลำดับ อัตราคอม และเงื่อนไขขั้นต่ำของยศ — บันทึกแล้วเพิ่มเงื่อนไขละเอียด รางวัล และสิทธิพิเศษต่อได้ที่หน้าเงื่อนไขของยศ" :back="route('admin.ranks.index')" />

    @if($errors->any())
        <div class="tr-alert is-danger" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>บันทึกไม่สำเร็จ — ตรวจช่องที่มีข้อความสีแดง<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.ranks.store') }}" class="space-y-4"
          x-data="mldRankForm(@js([
              'name' => old('name', ''),
              'nameTh' => old('name_th', ''),
              'color' => old('color', '#3B82F6'),
              'badge' => old('badge_icon', ''),
              'stars' => old('stars', 1),
              'level' => old('level', 1),
          ]))"
          @pageshow.window="busy = false"
          @submit="if (busy) { $event.preventDefault(); return; } busy = true">
        @csrf

        <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
            <div class="flex flex-col gap-4 min-w-0">
                <section class="tr-card">
                {{-- ===== ข้อมูลยศ ===== --}}
                <x-royal.section title="ข้อมูลยศ" icon="fa-medal">
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ชื่อยศ (อังกฤษ) *</span>
                            <input type="text" name="name" x-model="name" class="tr-input" maxlength="255" placeholder="เช่น Bronze, Silver, Gold" required>
                            @error('name')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ชื่อยศ (ไทย)</span>
                            <input type="text" name="name_th" x-model="nameTh" class="tr-input" maxlength="255" placeholder="เช่น ทองแดง, เงิน, ทอง">
                            @error('name_th')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ลำดับยศ *</span>
                            <input type="number" name="level" x-model="level" class="tr-input" min="1" step="1" inputmode="numeric" required>
                            <span class="tr-help">ตัวเลขสูงกว่า = ยศสูงกว่า · ห้ามซ้ำกับยศอื่น</span>
                            @error('level')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">จำนวนดาว *</span>
                            <input type="number" name="stars" x-model="stars" class="tr-input" min="1" max="10" step="1" inputmode="numeric" required>
                            <span class="tr-help">ดาวที่แสดงในผังสายงาน (1–10)</span>
                            @error('stars')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <div class="flex flex-col gap-1.5 min-w-0">
                            <label class="tr-label" for="rank-color">สีของยศ *</label>
                            <div class="flex flex-wrap gap-2">
                                <input type="color" class="tr-input flex-none !w-14" aria-label="เลือกสี"
                                       :value="isHex(color) ? color : '#000000'" @input="color = $event.target.value">
                                <input id="rank-color" type="text" name="color" x-model="color" class="tr-input flex-1 min-w-0" maxlength="20" placeholder="#3B82F6" required>
                            </div>
                            @error('color')<span class="tr-error">{{ $message }}</span>@enderror
                        </div>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ไอคอนป้าย (อีโมจิ)</span>
                            <input type="text" name="badge_icon" x-model="badge" class="tr-input" maxlength="10" placeholder="🥉">
                            <span class="tr-help">เช่น 🥉 🥈 🥇 💎</span>
                            @error('badge_icon')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ไอคอนรูปภาพ (URL หรือ path)</span>
                            <input type="text" name="icon" value="{{ old('icon') }}" class="tr-input" maxlength="255" placeholder="/images/ranks/bronze.webp">
                            @error('icon')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </x-royal.section>

                {{-- ===== คำอธิบาย ===== --}}
                <x-royal.section title="คำอธิบาย" icon="fa-align-left">
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คำอธิบาย (ไทย)</span>
                            <textarea name="description_th" rows="3" class="tr-textarea" placeholder="คำอธิบายของยศนี้">{{ old('description_th') }}</textarea>
                            @error('description_th')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คำอธิบาย (อังกฤษ · ไม่บังคับ)</span>
                            <textarea name="description" rows="3" class="tr-textarea">{{ old('description') }}</textarea>
                            @error('description')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </x-royal.section>

                {{-- ===== ผลประโยชน์ ===== --}}
                <x-royal.section title="ผลประโยชน์" icon="fa-coins">
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">อัตราคอมมิชชั่น (%) *</span>
                            <input type="number" name="commission_rate" value="{{ old('commission_rate', 5) }}" class="tr-input" min="0" max="100" step="0.01" inputmode="decimal" required>
                            @error('commission_rate')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ตัวคูณโบนัส *</span>
                            <input type="number" name="bonus_multiplier" value="{{ old('bonus_multiplier', 1) }}" class="tr-input" min="1" step="0.1" inputmode="decimal" required>
                            <span class="tr-help">1 = ไม่คูณเพิ่ม</span>
                            @error('bonus_multiplier')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </x-royal.section>

                {{-- ===== เงื่อนไขขั้นต่ำ ===== --}}
                <x-royal.section title="เงื่อนไขขั้นต่ำ" icon="fa-list-check" hint="ต้องถึงทุกข้อจึงเลื่อนเป็นยศนี้">
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ยอดขายขั้นต่ำ (บาท) *</span>
                            <input type="number" name="min_sales" value="{{ old('min_sales', 0) }}" class="tr-input" min="0" step="0.01" inputmode="decimal" required>
                            @error('min_sales')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">จำนวนแนะนำขั้นต่ำ (คน) *</span>
                            <input type="number" name="min_referrals" value="{{ old('min_referrals', 0) }}" class="tr-input" min="0" step="1" inputmode="numeric" required>
                            @error('min_referrals')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คะแนนขั้นต่ำ *</span>
                            <input type="number" name="min_points" value="{{ old('min_points', 0) }}" class="tr-input" min="0" step="1" inputmode="numeric" required>
                            @error('min_points')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </x-royal.section>
                </section>
            </div>

            {{-- ===== ตัวอย่างป้ายยศ ===== --}}
            <div class="flex flex-col gap-4 min-w-0">
                <div class="tr-card tr-card-body">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-eye"></i> ตัวอย่างป้ายยศ</span></div>
                    <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line !p-0 !border-0">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-xl text-white bg-[var(--rc,var(--tr-navy))] !w-16 !h-16 !text-3xl" :style="swatchStyle()" x-text="badgeText()" aria-hidden="true"></span>
                        <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                            <b x-text="displayName()"></b>
                            <small x-text="'ลำดับยศ ' + (parseInt(level) || '-') + ' · ' + starText()"></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tr-savebar">
            <span class="flex-1"></span>
            <a href="{{ route('admin.ranks.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                <span x-text="busy ? 'กำลังบันทึก…' : 'สร้างยศ'">สร้างยศ</span>
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    /**
     * ฟอร์มยศ — ตัวอย่างป้ายยศตามที่กรอก + กันกดบันทึกซ้ำ
     * สีใส่ใน CSS เฉพาะเมื่อเป็นรหัส #RRGGBB ที่ถูกต้อง (ไม่เอาข้อความดิบไปต่อใน style)
     */
    function mldRankForm(cfg) {
        return {
            name: cfg.name || '',
            nameTh: cfg.nameTh || '',
            color: cfg.color || '#3B82F6',
            badge: cfg.badge || '',
            stars: cfg.stars,
            level: cfg.level,
            busy: false,
            isHex(v) { return /^#[0-9a-f]{6}$/i.test(String(v || '').trim()); },
            swatchStyle() { return this.isHex(this.color) ? '--rc:' + this.color.trim() : ''; },
            displayName() { return (this.nameTh || '').trim() || (this.name || '').trim() || 'ชื่อยศ'; },
            badgeText() { return (this.badge || '').trim() || ((this.name || '').trim().charAt(0) || '?').toUpperCase(); },
            starText() { const n = Math.max(1, Math.min(10, parseInt(this.stars) || 1)); return '★'.repeat(n); },
        };
    }
</script>
@endpush
