{{--
    กรอบอวาต้าร์ประจำยศ — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RankController::avatarFrames ส่ง $ranks (เรียงตามลำดับยศ)
    อัปโหลด POST admin.ranks.upload-frame (avatar_frame, frame_animation) · ลบ DELETE admin.ranks.delete-frame
    เปลี่ยนการเคลื่อนไหว POST admin.ranks.update-animation (JSON frame_animation)
    สิ่งที่เปลี่ยน:
      - เปลี่ยนการเคลื่อนไหวแล้วไม่ต้อง alert + โหลดหน้าใหม่ → แจ้งด้วย toast และเปลี่ยนตัวอย่างในหน้าทันที
        ส่งไม่สำเร็จ → แจ้งเป็นภาษาไทยและคืนค่าเดิมในช่องเลือก (เดิมเงียบ หรือ alert ข้อความเดียวทุกกรณี)
      - ฟอร์มอัปโหลดเลือกการเคลื่อนไหวเดิมของยศไว้ให้ (เดิมเริ่มที่ "ไม่มี" ทุกครั้ง อัปโหลดแล้วการเคลื่อนไหวหาย)
      - อัปโหลดไม่ผ่าน (ไฟล์ผิดชนิด/ใหญ่เกิน) → แสดงข้อผิดพลาดในการ์ดของยศนั้น (เดิมไม่แสดง)
      - ยศลำดับที่ไม่มีกรอบสำเร็จรูป (มีแค่ 1–8) และยังไม่ได้อัปโหลด → แสดงข้อความแทน ไม่ให้ทั้งหน้าพัง
    คำศัพท์: "ยศ" = Rank (ไม่ใช่ "ระดับสมาชิก")
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'กรอบอวาต้าร์ประจำยศ')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $animations = [
        'none' => 'ไม่เคลื่อนไหว',
        'pulse' => 'เต้นเป็นจังหวะ (Pulse)',
        'glow' => 'เรืองแสง (Glow)',
        'sparkle' => 'วิบวับ (Sparkle)',
        'rotate' => 'หมุน (Rotate)',
    ];
    $uploadFailedRank = (int) old('_rank', 0);
    // แสดงตัวอย่างได้เมื่อมีกรอบที่อัปโหลด หรือมีกรอบสำเร็จรูปของลำดับนั้น (components/rank-avatar-frames/level-N)
    $canPreview = fn ($rank) => $rank->hasCustomFrame() || view()->exists('components.rank-avatar-frames.level-'.(int) $rank->level);
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ยศสมาชิก · กรอบอวาต้าร์</div>
            <h1 class="mld-title">กรอบอวาต้าร์ประจำยศ 🖼️</h1>
            <p class="mld-sub">กรอบรอบรูปโปรไฟล์ของสมาชิกตามยศที่ถือ — ยศที่ไม่ได้อัปโหลดกรอบเองจะใช้กรอบสำเร็จรูปของระบบ</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.ranks.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการยศ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach
    @if($errors->any() && ! $uploadFailedRank)
        <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
    @endif

    <div class="mld-alert mld-alert--warn">
        <i class="fas fa-circle-info"></i>
        <div>
            <b>คำแนะนำไฟล์กรอบ</b>
            <ul>
                <li>ไฟล์ PNG, SVG หรือ WebP ขนาดไม่เกิน 2MB — พื้นหลังโปร่งใสเพื่อให้เห็นรูปโปรไฟล์ตรงกลาง</li>
                <li>สี่เหลี่ยมจัตุรัส (1:1) อย่างน้อย 200×200 พิกเซล</li>
                <li>การเคลื่อนไหวมีผลกับกรอบที่อัปโหลดเท่านั้น — กรอบสำเร็จรูปมีลูกเล่นของตัวเองอยู่แล้ว</li>
            </ul>
        </div>
    </div>

    @if($ranks->isEmpty())
        <div class="tp-card mld-card">
            <p class="mld-empty">ยังไม่มียศในระบบ — <a class="mld-link" href="{{ route('admin.ranks.create') }}">สร้างยศก่อน</a> แล้วค่อยมาตั้งกรอบ</p>
        </div>
    @else
        <div class="mld-frames">
            @foreach($ranks as $rank)
                @php
                    $rankName = $rank->name_th ?: $rank->name;
                    $hasCustom = $rank->hasCustomFrame();
                    $curAnim = array_key_exists((string) $rank->frame_animation, $animations) ? (string) $rank->frame_animation : 'none';
                    $failedHere = $uploadFailedRank === (int) $rank->id;
                @endphp
                <div class="tp-card mld-card mld-panel" @pageshow.window="uploading = false"
                     x-data="mldFrameCard(@js([
                         'rankId' => $rank->id,
                         'anim' => $curAnim,
                         'openUpload' => $failedHere,
                         'url' => route('admin.ranks.update-animation', $rank),
                     ]))">
                    <div class="mld-person mld-person--flat">
                        <x-rank-icon :rank="$rank" size="md" />
                        <div class="mld-person__txt">
                            <b>{{ $rankName }}</b>
                            <small>ลำดับยศ {{ $rank->level }}{{ $rank->is_active ? '' : ' · ปิดใช้งาน' }}</small>
                        </div>
                        <span class="mld-tag {{ $hasCustom ? 'mld-tag--ok' : 'mld-tag--off' }}">{{ $hasCustom ? 'อัปโหลดเอง' : 'สำเร็จรูป' }}</span>
                    </div>

                    <div class="mld-frame__preview" data-rank-frame="{{ $rank->id }}">
                        @if($canPreview($rank))
                            <x-rank-avatar :rank-level="$rank->level" :rank="$rank" size="xl"
                                           src="https://ui-avatars.com/api/?name={{ urlencode($rank->name) }}&background=random" />
                        @else
                            <p class="mld-empty">ยังไม่มีกรอบสำเร็จรูปสำหรับยศลำดับ {{ $rank->level }} — อัปโหลดกรอบเองได้</p>
                        @endif
                    </div>

                    <p class="mld-muted">
                        @if($hasCustom)
                            <i class="fas fa-image"></i> ไฟล์: <span class="mld-code">{{ basename((string) $rank->avatar_frame) }}</span>
                        @else
                            <i class="fas fa-wand-magic-sparkles"></i> ใช้กรอบสำเร็จรูปของระบบ
                        @endif
                    </p>

                    <label class="mld-field">
                        <span class="mld-label">การเคลื่อนไหวของกรอบ</span>
                        <select class="mld-input" x-model="anim" @change="saveAnimation()" :disabled="saving">
                            @foreach($animations as $animKey => $animLabel)
                                <option value="{{ $animKey }}">{{ $animLabel }}</option>
                            @endforeach
                        </select>
                        <span class="mld-hint" x-show="saving" x-cloak><i class="fas fa-spinner fa-spin"></i> กำลังบันทึก…</span>
                        @unless($hasCustom)
                            <span class="mld-hint">เห็นผลเมื่ออัปโหลดกรอบเองแล้ว</span>
                        @endunless
                    </label>

                    <div class="mld-actions">
                        <button type="button" class="tp-btn" @click="showUpload = !showUpload" :aria-expanded="showUpload.toString()">
                            <i class="fas fa-upload"></i> <span x-text="showUpload ? 'ปิด' : '{{ $hasCustom ? 'เปลี่ยนกรอบ' : 'อัปโหลดกรอบ' }}'">{{ $hasCustom ? 'เปลี่ยนกรอบ' : 'อัปโหลดกรอบ' }}</span>
                        </button>
                        @if($hasCustom)
                            <form method="POST" action="{{ route('admin.ranks.delete-frame', $rank) }}"
                                  x-data="{ busy: false }" @pageshow.window="busy = false"
                                  @submit="if (busy || !confirm(@js('ลบกรอบที่อัปโหลดของยศ '.$rankName.' ? ยศนี้จะกลับไปใช้กรอบสำเร็จรูป'))) { $event.preventDefault(); return; } busy = true">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tp-btn" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบกรอบ</button>
                            </form>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('admin.ranks.upload-frame', $rank) }}" enctype="multipart/form-data" class="mld-panel"
                          x-show="showUpload" x-cloak
                          @submit="if (uploading) { $event.preventDefault(); return; } uploading = true">
                        @csrf
                        <input type="hidden" name="_rank" value="{{ $rank->id }}">
                        @if($failedHere && $errors->any())
                            <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                        @endif
                        <label class="mld-field">
                            <span class="mld-label">ไฟล์กรอบ (PNG / SVG / WebP ≤ 2MB) *</span>
                            <input type="file" name="avatar_frame" accept=".png,.svg,.webp,image/png,image/svg+xml,image/webp" class="mld-input mld-input--file" required>
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">การเคลื่อนไหว</span>
                            <select name="frame_animation" class="mld-input">
                                @foreach($animations as $animKey => $animLabel)
                                    <option value="{{ $animKey }}" @selected(($failedHere ? old('frame_animation', $curAnim) : $curAnim) === $animKey)>{{ $animLabel }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="mld-actions">
                            <button type="submit" class="tp-btn tp-btn-primary" :disabled="uploading"><i class="fas" :class="uploading ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> <span x-text="uploading ? 'กำลังอัปโหลด…' : 'บันทึกกรอบ'">บันทึกกรอบ</span></button>
                        </div>
                    </form>
                </div>
            @endforeach
        </div>

        {{-- ===== ตัวอย่างทุกขนาด ===== --}}
        <div class="tp-card mld-card">
            <div class="mld-h"><span><i class="fas fa-eye"></i> ตัวอย่างกรอบทุกขนาด</span><small>ใช้รูปโปรไฟล์ของคุณเป็นตัวอย่าง</small></div>
            <div class="mld-scroll">
                <table class="mld-table">
                    <thead>
                        <tr><th>ยศ</th><th class="r">XS</th><th class="r">SM</th><th class="r">MD</th><th class="r">LG</th><th class="r">XL</th></tr>
                    </thead>
                    <tbody>
                        @foreach($ranks as $rank)
                            <tr data-rank-frame="{{ $rank->id }}">
                                <td>
                                    <div class="mld-person mld-person--flat mld-maxw">
                                        <x-rank-icon :rank="$rank" size="sm" />
                                        <div class="mld-person__txt"><b>{{ $rank->name_th ?: $rank->name }}</b></div>
                                    </div>
                                </td>
                                @if($canPreview($rank))
                                    @foreach(['xs', 'sm', 'md', 'lg', 'xl'] as $size)
                                        <td class="r"><x-rank-avatar :rank-level="$rank->level" :rank="$rank" :size="$size" :show-badge="! in_array($size, ['xs', 'sm'], true)" /></td>
                                    @endforeach
                                @else
                                    <td colspan="5"><span class="mld-ink2">ยังไม่มีกรอบสำหรับยศลำดับ {{ $rank->level }}</span></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    /**
     * การ์ดกรอบของยศหนึ่งยศ — เปลี่ยนการเคลื่อนไหว (JSON) + เปิด/ปิดฟอร์มอัปโหลด + กันกดซ้ำ
     * บันทึกสำเร็จ → สลับคลาส animate-*-frame ของรูปกรอบในหน้า (คลาสเดียวกับ components/rank-avatar) ไม่ต้องโหลดหน้าใหม่
     * ไม่สำเร็จ → แจ้งภาษาไทย แล้วคืนค่าเดิมในช่องเลือก
     */
    function mldFrameCard(cfg) {
        const animClass = { none: '', pulse: 'animate-pulse-frame', glow: 'animate-glow-frame', sparkle: 'animate-sparkle-frame', rotate: 'animate-rotate-frame' };
        return {
            anim: cfg.anim || 'none',
            saved: cfg.anim || 'none',
            saving: false,
            showUpload: !!cfg.openUpload,
            uploading: false,

            notify(type, message) { this.$dispatch('notify', { type, message }); },
            csrf() { const m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; },

            async saveAnimation() {
                if (this.saving || this.anim === this.saved) return;
                this.saving = true;
                try {
                    const res = await fetch(cfg.url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() },
                        body: JSON.stringify({ frame_animation: this.anim }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) throw this.errorText(res.status, data);
                    this.saved = this.anim;
                    this.applyPreview();
                    this.notify('success', 'บันทึกการเคลื่อนไหวของกรอบแล้ว');
                } catch (e) {
                    this.anim = this.saved;
                    this.notify('error', typeof e === 'string' ? e : 'บันทึกไม่สำเร็จ ตรวจการเชื่อมต่อแล้วลองใหม่');
                } finally {
                    this.saving = false;
                }
            },

            // ข้อความผิดพลาดภาษาไทยตามสถานะ — ไม่แสดงข้อความดิบจากเซิร์ฟเวอร์ (ยกเว้นข้อความ validation ซึ่งเป็นภาษาไทยอยู่แล้ว)
            errorText(status, data) {
                if (status === 422 && data && data.errors) {
                    const first = Object.values(data.errors)[0];
                    if (first && first[0]) return String(first[0]);
                }
                if (status === 419) return 'เซสชันหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่';
                if (status === 403) return 'ไม่มีสิทธิ์แก้ไขยศนี้';
                return 'บันทึกไม่สำเร็จ กรุณาลองใหม่';
            },

            // สลับคลาสการเคลื่อนไหวของรูปกรอบที่อัปโหลด (img alt="Rank Frame" ใน components/rank-avatar) ทุกขนาดของยศนี้
            applyPreview() {
                const all = Object.values(animClass).filter(Boolean);
                document.querySelectorAll('[data-rank-frame="' + cfg.rankId + '"] img[alt="Rank Frame"]').forEach((img) => {
                    img.classList.remove(...all);
                    if (animClass[this.anim]) img.classList.add(animClass[this.anim]);
                });
            },
        };
    }
</script>
@endpush
