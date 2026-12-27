{{--
    แก้ไขยศ — ธีม V4 (2026-12-18 ยกจาก v3)
    ส่ง PUT admin.ranks.update (RankController::update) · ชื่อช่องเหมือนเดิมทุกช่อง
    🐛 แก้ (2026-12-18):
      - ฟอร์มลบเคยซ้อนอยู่ในฟอร์มแก้ไข (HTML ไม่ยอมให้ฟอร์มซ้อน) → เมื่อยศไม่มีสมาชิก ปุ่ม "ลบ" ส่งฟอร์มแก้ไขที่มี _method=DELETE
        โดยไม่ถาม confirm และปุ่ม "บันทึก" หลุดออกนอกฟอร์ม กดแล้วไม่บันทึก → ย้ายฟอร์มลบออกมาเป็นการ์ดแยกด้านล่าง
      - ติ๊ก "เปิดใช้งาน" ออกแล้วบันทึกไม่ได้ (checkbox ที่ไม่ติ๊กไม่ถูกส่ง) → มี hidden 0 นำหน้า
    คำศัพท์: "ยศ" = Rank (ไม่ใช่ "ระดับสมาชิก")
--}}
@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'แก้ไขยศ · '.($rank->name_th ?: $rank->name))

@php
    $rankName = $rank->name_th ?: $rank->name;
    $usersCount = $rank->users()->count();
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header :title="'แก้ไขยศ '.$rankName" icon="fa-pen" class="!mb-0" :sub="'แก้อัตราคอมหรือตัวคูณโบนัสมีผลกับสมาชิกทุกคนที่ถือยศนี้ ('.number_format($usersCount).' คน)'" :back="route('admin.ranks.index')">
        <a href="{{ route('admin.ranks.settings', $rank) }}" class="tr-btn"><i class="fas fa-list-check" aria-hidden="true"></i> เงื่อนไข · รางวัล</a>
    </x-royal.page-header>

    @if($errors->any())
        <div class="tr-alert is-danger" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>บันทึกไม่สำเร็จ — ตรวจช่องที่มีข้อความสีแดง<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.ranks.update', $rank) }}" class="space-y-4"
          x-data="mldRankForm(@js([
              'name' => old('name', $rank->name),
              'nameTh' => old('name_th', $rank->name_th),
              'color' => old('color', $rank->color),
              'badge' => old('badge_icon', $rank->badge_icon),
              'stars' => old('stars', $rank->stars ?? 1),
              'level' => old('level', $rank->level),
          ]))"
          @pageshow.window="busy = false"
          @submit="if (busy) { $event.preventDefault(); return; } busy = true">
        @csrf
        @method('PUT')

        <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
            <div class="flex flex-col gap-4 min-w-0">
                <section class="tr-card">
                {{-- ===== ข้อมูลยศ ===== --}}
                <x-royal.section title="ข้อมูลยศ" icon="fa-medal">
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ชื่อยศ (อังกฤษ) *</span>
                            <input type="text" name="name" x-model="name" class="tr-input" maxlength="255" required>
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
                            <input type="text" name="icon" value="{{ old('icon', $rank->icon) }}" class="tr-input" maxlength="255" placeholder="/images/ranks/bronze.webp">
                            @error('icon')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </x-royal.section>

                {{-- ===== คำอธิบาย ===== --}}
                <x-royal.section title="คำอธิบาย" icon="fa-align-left">
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คำอธิบาย (ไทย)</span>
                            <textarea name="description_th" rows="3" class="tr-textarea">{{ old('description_th', $rank->description_th) }}</textarea>
                            @error('description_th')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คำอธิบาย (อังกฤษ · ไม่บังคับ)</span>
                            <textarea name="description" rows="3" class="tr-textarea">{{ old('description', $rank->description) }}</textarea>
                            @error('description')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </x-royal.section>

                {{-- ===== ผลประโยชน์ ===== --}}
                <x-royal.section title="ผลประโยชน์" icon="fa-coins">
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">อัตราคอมมิชชั่น (%) *</span>
                            <input type="number" name="commission_rate" value="{{ old('commission_rate', $rank->commission_rate) }}" class="tr-input" min="0" max="100" step="0.01" inputmode="decimal" required>
                            @error('commission_rate')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ตัวคูณโบนัส *</span>
                            <input type="number" name="bonus_multiplier" value="{{ old('bonus_multiplier', $rank->bonus_multiplier) }}" class="tr-input" min="1" step="0.1" inputmode="decimal" required>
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
                            <input type="number" name="min_sales" value="{{ old('min_sales', $rank->min_sales) }}" class="tr-input" min="0" step="0.01" inputmode="decimal" required>
                            @error('min_sales')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">จำนวนแนะนำขั้นต่ำ (คน) *</span>
                            <input type="number" name="min_referrals" value="{{ old('min_referrals', $rank->min_referrals) }}" class="tr-input" min="0" step="1" inputmode="numeric" required>
                            @error('min_referrals')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คะแนนขั้นต่ำ *</span>
                            <input type="number" name="min_points" value="{{ old('min_points', $rank->min_points) }}" class="tr-input" min="0" step="1" inputmode="numeric" required>
                            @error('min_points')<span class="tr-error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </x-royal.section>
                </section>
            </div>

            <div class="flex flex-col gap-4 min-w-0">
                {{-- ===== ตัวอย่างป้ายยศ ===== --}}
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

                {{-- ===== สถานะ ===== --}}
                <div class="tr-card tr-card-body">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-toggle-on"></i> สถานะ</span></div>
                    <input type="hidden" name="is_active" value="0">
                    <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rank->is_active))>
                        <span>เปิดใช้งานยศนี้</span>
                    </label>
                    <p class="text-xs text-tr-muted">ปิดแล้วระบบไม่เลื่อนใครขึ้นยศนี้ — สมาชิกที่ถือยศอยู่ไม่ถูกปลด</p>
                    @error('is_active')<p class="tr-error">{{ $message }}</p>@enderror
                </div>

                {{-- ===== สรุป ===== --}}
                <div class="tr-card tr-card-body">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-circle-info"></i> ยศนี้ตอนนี้</span></div>
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                        <li><span>สมาชิกที่ถือยศนี้</span><span class="amt">{{ number_format($usersCount) }} คน</span></li>
                        <li><span>เงื่อนไขละเอียด</span><span class="amt">{{ number_format($rank->requirements->count()) }} ข้อ</span></li>
                        <li><span>โบนัส / รางวัล</span><span class="amt">{{ number_format($rank->bonuses->count()) }} รายการ</span></li>
                        <li><span>สิทธิพิเศษ</span><span class="amt">{{ number_format(count($rank->privileges ?? [])) }} อย่าง</span></li>
                    </ul>
                    <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold mt-3" href="{{ route('admin.ranks.settings', $rank) }}"><i class="fas fa-list-check"></i> ตั้งเงื่อนไข · รางวัล · สิทธิพิเศษ</a>
                </div>
            </div>
        </div>

        <div class="tr-savebar">
            <span class="flex-1"></span>
            <a href="{{ route('admin.ranks.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึกการเปลี่ยนแปลง'">บันทึกการเปลี่ยนแปลง</span>
            </button>
        </div>
    </form>

    {{-- ===== ลบยศ — ฟอร์มแยก (ห้ามซ้อนในฟอร์มแก้ไข) ===== --}}
    <div class="tr-card tr-card-body">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-trash"></i> ลบยศ</span></div>
        @if($usersCount === 0)
            <form method="POST" action="{{ route('admin.ranks.destroy', $rank) }}" class="flex flex-wrap gap-2"
                  x-data="{ busy: false }" @pageshow.window="busy = false"
                  data-confirm="{{ 'ลบยศ '.$rankName.' ? ลบแล้วเงื่อนไขและรางวัลของยศนี้จะหายไปด้วย และกู้คืนไม่ได้' }}" data-confirm-tone="danger" data-confirm-ok="ลบ">
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบยศนี้</button>
                <span class="tr-help">ยังไม่มีสมาชิกถือยศนี้ จึงลบได้</span>
            </form>
        @else
            <p class="text-xs text-tr-muted">ลบไม่ได้ — ยังมีสมาชิกถือยศนี้ {{ number_format($usersCount) }} คน · ปิดใช้งานแทนได้ที่การ์ดสถานะด้านบน</p>
        @endif
    </div>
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
