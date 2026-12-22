{{--
    แก้ไขยศ — ธีม V4 (2026-12-18 ยกจาก v3)
    ส่ง PUT admin.ranks.update (RankController::update) · ชื่อช่องเหมือนเดิมทุกช่อง
    🐛 แก้ (2026-12-18):
      - ฟอร์มลบเคยซ้อนอยู่ในฟอร์มแก้ไข (HTML ไม่ยอมให้ฟอร์มซ้อน) → เมื่อยศไม่มีสมาชิก ปุ่ม "ลบ" ส่งฟอร์มแก้ไขที่มี _method=DELETE
        โดยไม่ถาม confirm และปุ่ม "บันทึก" หลุดออกนอกฟอร์ม กดแล้วไม่บันทึก → ย้ายฟอร์มลบออกมาเป็นการ์ดแยกด้านล่าง
      - ติ๊ก "เปิดใช้งาน" ออกแล้วบันทึกไม่ได้ (checkbox ที่ไม่ติ๊กไม่ถูกส่ง) → มี hidden 0 นำหน้า
    คำศัพท์: "ยศ" = Rank (ไม่ใช่ "ระดับสมาชิก")
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'แก้ไขยศ · '.($rank->name_th ?: $rank->name))

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $rankName = $rank->name_th ?: $rank->name;
    $usersCount = $rank->users()->count();
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ยศสมาชิก · แก้ไข</div>
            <h1 class="mld-title">แก้ไขยศ {{ $rankName }}</h1>
            <p class="mld-sub">แก้อัตราคอมหรือตัวคูณโบนัสมีผลกับสมาชิกทุกคนที่ถือยศนี้ ({{ number_format($usersCount) }} คน)</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.ranks.settings', $rank) }}" class="tp-btn"><i class="fas fa-list-check"></i> เงื่อนไข · รางวัล</a>
            <a href="{{ route('admin.ranks.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการยศ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach
    @if($errors->any())
        <div class="mld-alert mld-alert--bad" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>บันทึกไม่สำเร็จ — ตรวจช่องที่มีข้อความสีแดง<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.ranks.update', $rank) }}" class="mld-panel"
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

        <div class="mld-gp">
            <div class="mld-col">
                {{-- ===== ข้อมูลยศ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-medal"></i> ข้อมูลยศ</span></div>
                    <div class="mld-form">
                        <label class="mld-field">
                            <span class="mld-label">ชื่อยศ (อังกฤษ) *</span>
                            <input type="text" name="name" x-model="name" class="mld-input" maxlength="255" required>
                            @error('name')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">ชื่อยศ (ไทย)</span>
                            <input type="text" name="name_th" x-model="nameTh" class="mld-input" maxlength="255" placeholder="เช่น ทองแดง, เงิน, ทอง">
                            @error('name_th')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">ลำดับยศ *</span>
                            <input type="number" name="level" x-model="level" class="mld-input" min="1" step="1" inputmode="numeric" required>
                            <span class="mld-hint">ตัวเลขสูงกว่า = ยศสูงกว่า · ห้ามซ้ำกับยศอื่น</span>
                            @error('level')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">จำนวนดาว *</span>
                            <input type="number" name="stars" x-model="stars" class="mld-input" min="1" max="10" step="1" inputmode="numeric" required>
                            <span class="mld-hint">ดาวที่แสดงในผังสายงาน (1–10)</span>
                            @error('stars')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <div class="mld-field">
                            <label class="mld-label" for="rank-color">สีของยศ *</label>
                            <div class="mld-actions">
                                <input type="color" class="mld-input mld-input--color" aria-label="เลือกสี"
                                       :value="isHex(color) ? color : '#000000'" @input="color = $event.target.value">
                                <input id="rank-color" type="text" name="color" x-model="color" class="mld-input mld-grow" maxlength="20" placeholder="#3B82F6" required>
                            </div>
                            @error('color')<span class="mld-err">{{ $message }}</span>@enderror
                        </div>
                        <label class="mld-field">
                            <span class="mld-label">ไอคอนป้าย (อีโมจิ)</span>
                            <input type="text" name="badge_icon" x-model="badge" class="mld-input" maxlength="10" placeholder="🥉">
                            <span class="mld-hint">เช่น 🥉 🥈 🥇 💎</span>
                            @error('badge_icon')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">ไอคอนรูปภาพ (URL หรือ path)</span>
                            <input type="text" name="icon" value="{{ old('icon', $rank->icon) }}" class="mld-input" maxlength="255" placeholder="/images/ranks/bronze.svg">
                            @error('icon')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>

                {{-- ===== คำอธิบาย ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-align-left"></i> คำอธิบาย</span></div>
                    <div class="mld-form">
                        <label class="mld-field">
                            <span class="mld-label">คำอธิบาย (ไทย)</span>
                            <textarea name="description_th" rows="3" class="mld-input">{{ old('description_th', $rank->description_th) }}</textarea>
                            @error('description_th')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">คำอธิบาย (อังกฤษ · ไม่บังคับ)</span>
                            <textarea name="description" rows="3" class="mld-input">{{ old('description', $rank->description) }}</textarea>
                            @error('description')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>

                {{-- ===== ผลประโยชน์ ===== --}}
                <div class="tp-card mld-card mld-card--mg">
                    <div class="mld-h"><span><i class="fas fa-coins"></i> ผลประโยชน์</span></div>
                    <div class="mld-form">
                        <label class="mld-field">
                            <span class="mld-label">อัตราคอมมิชชั่น (%) *</span>
                            <input type="number" name="commission_rate" value="{{ old('commission_rate', $rank->commission_rate) }}" class="mld-input" min="0" max="100" step="0.01" inputmode="decimal" required>
                            @error('commission_rate')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">ตัวคูณโบนัส *</span>
                            <input type="number" name="bonus_multiplier" value="{{ old('bonus_multiplier', $rank->bonus_multiplier) }}" class="mld-input" min="1" step="0.1" inputmode="decimal" required>
                            <span class="mld-hint">1 = ไม่คูณเพิ่ม</span>
                            @error('bonus_multiplier')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>

                {{-- ===== เงื่อนไขขั้นต่ำ ===== --}}
                <div class="tp-card mld-card mld-card--pv">
                    <div class="mld-h"><span><i class="fas fa-list-check"></i> เงื่อนไขขั้นต่ำ</span><small>ต้องถึงทุกข้อจึงเลื่อนเป็นยศนี้</small></div>
                    <div class="mld-form">
                        <label class="mld-field">
                            <span class="mld-label">ยอดขายขั้นต่ำ (บาท) *</span>
                            <input type="number" name="min_sales" value="{{ old('min_sales', $rank->min_sales) }}" class="mld-input" min="0" step="0.01" inputmode="decimal" required>
                            @error('min_sales')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">จำนวนแนะนำขั้นต่ำ (คน) *</span>
                            <input type="number" name="min_referrals" value="{{ old('min_referrals', $rank->min_referrals) }}" class="mld-input" min="0" step="1" inputmode="numeric" required>
                            @error('min_referrals')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">คะแนนขั้นต่ำ *</span>
                            <input type="number" name="min_points" value="{{ old('min_points', $rank->min_points) }}" class="mld-input" min="0" step="1" inputmode="numeric" required>
                            @error('min_points')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>
            </div>

            <div class="mld-col">
                {{-- ===== ตัวอย่างป้ายยศ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-eye"></i> ตัวอย่างป้ายยศ</span></div>
                    <div class="mld-person mld-person--flat">
                        <span class="mld-swatch mld-swatch--lg" :style="swatchStyle()" x-text="badgeText()" aria-hidden="true"></span>
                        <div class="mld-person__txt">
                            <b x-text="displayName()"></b>
                            <small x-text="'ลำดับยศ ' + (parseInt(level) || '-') + ' · ' + starText()"></small>
                        </div>
                    </div>
                </div>

                {{-- ===== สถานะ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-toggle-on"></i> สถานะ</span></div>
                    <input type="hidden" name="is_active" value="0">
                    <label class="mld-check">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rank->is_active))>
                        <span>เปิดใช้งานยศนี้</span>
                    </label>
                    <p class="mld-muted">ปิดแล้วระบบไม่เลื่อนใครขึ้นยศนี้ — สมาชิกที่ถือยศอยู่ไม่ถูกปลด</p>
                    @error('is_active')<p class="mld-err">{{ $message }}</p>@enderror
                </div>

                {{-- ===== สรุป ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-circle-info"></i> ยศนี้ตอนนี้</span></div>
                    <ul class="mld-rows">
                        <li><span>สมาชิกที่ถือยศนี้</span><span class="amt">{{ number_format($usersCount) }} คน</span></li>
                        <li><span>เงื่อนไขละเอียด</span><span class="amt">{{ number_format($rank->requirements->count()) }} ข้อ</span></li>
                        <li><span>โบนัส / รางวัล</span><span class="amt">{{ number_format($rank->bonuses->count()) }} รายการ</span></li>
                        <li><span>สิทธิพิเศษ</span><span class="amt">{{ number_format(count($rank->privileges ?? [])) }} อย่าง</span></li>
                    </ul>
                    <a class="mld-link mld-gap-t" href="{{ route('admin.ranks.settings', $rank) }}"><i class="fas fa-list-check"></i> ตั้งเงื่อนไข · รางวัล · สิทธิพิเศษ</a>
                </div>
            </div>
        </div>

        <div class="mld-actions">
            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึกการเปลี่ยนแปลง'">บันทึกการเปลี่ยนแปลง</span>
            </button>
            <a href="{{ route('admin.ranks.index') }}" class="tp-btn">ยกเลิก</a>
        </div>
    </form>

    {{-- ===== ลบยศ — ฟอร์มแยก (ห้ามซ้อนในฟอร์มแก้ไข) ===== --}}
    <div class="tp-card mld-card">
        <div class="mld-h"><span><i class="fas fa-trash"></i> ลบยศ</span></div>
        @if($usersCount === 0)
            <form method="POST" action="{{ route('admin.ranks.destroy', $rank) }}" class="mld-actions"
                  x-data="{ busy: false }" @pageshow.window="busy = false"
                  @submit="if (busy || !confirm(@js('ลบยศ '.$rankName.' ? ลบแล้วเงื่อนไขและรางวัลของยศนี้จะหายไปด้วย และกู้คืนไม่ได้'))) { $event.preventDefault(); return; } busy = true">
                @csrf
                @method('DELETE')
                <button type="submit" class="tp-btn" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบยศนี้</button>
                <span class="mld-hint">ยังไม่มีสมาชิกถือยศนี้ จึงลบได้</span>
            </form>
        @else
            <p class="mld-muted">ลบไม่ได้ — ยังมีสมาชิกถือยศนี้ {{ number_format($usersCount) }} คน · ปิดใช้งานแทนได้ที่การ์ดสถานะด้านบน</p>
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
