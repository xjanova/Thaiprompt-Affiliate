{{--
    หน้าแอดมิน "แบ่งค่า GP" (ธีม V4 นวลทองคำ)

    ตัวแปรจาก Admin\GpSplitSettingsController::index():
      $config          GpSplitService::config()
      $roleRows        ตารางบทบาท 1 คน = 1 แถว {id, name, email, phone, member_code, member_type, blocked, avatar,
                       zone_claims, zone_profile, appointment, paid_total, roles:{ceo,keyman,zone}, saved:{ceo,keyman,zone}}
                       (old input ก่อน ไม่งั้นค่าตั้ง) · หาไม่เจอ = found: false
      $zoneOpenToAll   สวิตช์เปิดให้ทุกคนจองเขต (old input ก่อน)
      $totals          ยอดที่แบ่งแล้วต่อบทบาท [role => {total, orders}]
      $centralBalance  ยอดในกระเป๋ากลาง
      $recent          ส่วนแบ่งล่าสุด (paginate) · ดูทั้งหมด/กรอง/CSV ที่ admin.pricing.gp-split.payouts
      $stuckOrders     ออเดอร์ที่ cron แบ่งไม่สำเร็จ (gp_split_attempts) [{order_id, order_number, attempts, last_error, last_attempt_at, next_attempt_at}]
      $configErrors    ข้อผิดพลาดของค่าตั้งปัจจุบัน
      $maxLevels       จำนวนชั้นสูงสุดของผังบริหารสายงาน
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'แบ่งค่า GP')

@php
    $levelValues = [];
    foreach ($config['management_levels'] as $row) {
        $levelValues[(int) $row['level'] - 1] = (float) $row['percentage'];
    }
    $oldLevels = old('levels');
    $initLevels = [];
    for ($i = 0; $i < $maxLevels; $i++) {
        $initLevels[] = is_array($oldLevels) ? (float) ($oldLevels[$i] ?? 0) : (float) ($levelValues[$i] ?? 0);
    }
    $roleLabels = [
        'platform' => 'แพลตฟอร์ม',
        'ceo' => 'CEO',
        'keyman' => 'คีย์แมน (ฝ่ายบริหาร)',
        'management' => 'ค่าบริหารสายงาน',
        'central' => 'กระเป๋ากลาง',
    ];
@endphp

@section('content')
<div x-data="gpSplitForm()" style="display:flex; flex-direction:column; gap:18px;">

    <div>
        <div style="font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px;">หลังบ้าน · การเงินแพลตฟอร์ม · แบ่งค่า GP</div>
        <h1 style="font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0;">แบ่งค่า GP</h1>
        <div style="font-size:12.5px; color:var(--ink2); margin-top:4px; max-width:720px;">
            GP คือค่าที่ร้านจ่าย (อยู่ในราคาสินค้า ลูกค้าไม่เห็น) — เมื่อออเดอร์ส่งสำเร็จและพ้นระยะคืนสินค้าแล้ว (วันเดียวกับที่ปล่อยเงินร้าน) ระบบแบ่ง GP ตามสัดส่วนนี้แล้วโอนเข้ากระเป๋าผู้รับ
            ส่วนที่ไม่มีผู้รับคืนแพลตฟอร์มผ่านกระเป๋ากลาง · ผังบริหารสายงานแยกจากผังบริโภค (ที่คิดจาก PV ที่ร้านตั้ง)
        </div>
    </div>

    @if(session('success'))
        <div class="tp-card" style="padding:12px 16px; color:var(--tr-success); font-weight:700;"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="tp-card" style="padding:12px 16px; color:var(--tr-danger); font-weight:700;"><i class="fas fa-triangle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="tp-card" style="padding:12px 16px; color:var(--tr-danger);">
            @foreach($errors->all() as $message)
                <div><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
            @endforeach
        </div>
    @endif
    @foreach($configErrors as $message)
        <div class="tp-card" style="padding:12px 16px; color:var(--tr-warning);"><i class="fas fa-circle-exclamation"></i> ค่าตั้งปัจจุบัน: {{ $message }} — ระบบจะยังไม่แบ่ง GP จนกว่าจะแก้</div>
    @endforeach

    {{-- สรุปยอด --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px;">
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">กระเป๋ากลาง (GP ไม่มีผู้รับ)</div>
            <div style="font-size:22px; font-weight:800;">฿{{ number_format($centralBalance, 2) }}</div>
        </div>
        @foreach(['ceo', 'keyman', 'management', 'platform'] as $role)
            <div class="tp-card" style="padding:16px;">
                <div style="font-size:12px; color:var(--ink2);">จ่าย{{ $roleLabels[$role] }}แล้ว</div>
                <div style="font-size:22px; font-weight:800;">฿{{ number_format((float) ($totals[$role]->total ?? 0), 2) }}</div>
                <div style="font-size:11.5px; color:var(--ink2);">{{ number_format((int) ($totals[$role]->orders ?? 0)) }} ออเดอร์</div>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.pricing.gp-split.update') }}" style="display:flex; flex-direction:column; gap:18px;">
        @csrf

        {{-- สัดส่วน --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-chart-pie" style="color:var(--accent2);"></i> สัดส่วนการแบ่ง GP (รวมต้องได้ 100%)</div>

            <label style="display:inline-flex; align-items:center; gap:10px; min-height:44px; cursor:pointer; margin-bottom:10px;">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $config['enabled']))>
                <span style="font-weight:700;">เปิดการแบ่งค่า GP อัตโนมัติเมื่อออเดอร์ส่งสำเร็จและพ้นระยะคืนสินค้า</span>
            </label>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px;">
                @foreach(['platform_percent' => 'แพลตฟอร์ม', 'ceo_percent' => 'CEO', 'keymen_percent' => 'คีย์แมน (ฝ่ายบริหาร)', 'management_percent' => 'ค่าบริหารสายงาน'] as $field => $label)
                    <div>
                        <label for="gs-{{ $field }}" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">{{ $label }} (%)</label>
                        <input id="gs-{{ $field }}" type="number" step="0.01" min="0" max="100" name="{{ $field }}" class="tp-input"
                               x-model.number="parts.{{ $field }}" value="{{ old($field, $config[$field]) }}" required style="width:100%; min-height:44px;">
                    </div>
                @endforeach
            </div>
            <div style="margin-top:10px; font-size:13px; font-weight:700;" :style="{ color: Math.abs(partsSum() - 100) < 0.001 ? 'var(--tr-success)' : 'var(--tr-danger)' }">
                รวม <span x-text="fmt(partsSum())"></span>% <span x-show="Math.abs(partsSum() - 100) >= 0.001">— ต้องรวมได้ 100%</span>
            </div>
        </div>

        {{-- ตารางบทบาท (2026-12-20) แทนช่องเลือก CEO / คีย์แมน / ผู้จัดการเขต ที่เคยแยก 3 ช่อง — รายชื่อยังเก็บแยกเหมือนเดิม --}}
        @include('admin.pricing.partials.gp-roles-table')

        {{-- รากกลางผังผู้บริหาร --}}
        <div class="tp-card" style="padding:20px;">
            <label for="gs-root" class="tp-section-h" style="display:block; margin-bottom:6px;"><i class="fas fa-seedling" style="color:var(--accent2);"></i> รากกลางผังผู้บริหาร (รหัสสมาชิก)</label>
            <input id="gs-root" type="text" name="management_root_code" maxlength="64" class="tp-input" value="{{ old('management_root_code', $rootMember?->member_code) }}" placeholder="เช่น AB12CD34" style="width:100%; max-width:420px; min-height:44px;">
            <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">
                @if($rootMember)
                    ตอนนี้: {{ $rootMember->member_code }} {{ $rootMember->user?->name }}
                    @unless($rootMember->isBusiness()) <span style="color:var(--tr-danger);">(ยังไม่ใช่นักธุรกิจ — ไม่ถูกใช้เป็นราก)</span> @endunless
                @else
                    ยังไม่ได้ตั้ง — นักธุรกิจที่หานักธุรกิจด้านบนไม่เจอจะอยู่บนสุดของผัง
                @endif
                · นักธุรกิจใหม่ที่สายผู้แนะนำไม่มีนักธุรกิจเลย (หรืออัปเกรดโดยไม่กรอกรหัส) ต่อใต้คนนี้ · ถ้าคนนี้ยังเป็นผู้บริโภค ระบบตั้งเป็นนักธุรกิจให้ตอนบันทึก
            </div>
        </div>
        {{-- ผังบริหารสายงาน --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:6px;"><i class="fas fa-sitemap" style="color:var(--accent2);"></i> ผังบริหารสายงาน (สัดส่วนต่อชั้น)</div>
            <div style="font-size:12px; color:var(--ink2); margin-bottom:14px;">
                ไล่ผังผู้บริหาร (เฉพาะสมาชิกนักธุรกิจ) เหนือผู้ซื้อขึ้นไปทีละชั้น ไม่เกิน {{ $maxLevels }} ชั้น · ผู้ซื้อเป็นผู้บริโภค → ชั้น 1 = นักธุรกิจคนแรกบนสายผู้แนะนำ · ระบบแบ่งก้อนค่าบริหารสายงานตามสัดส่วนนี้ (หารด้วยผลรวม) ทุกชั้นมีคน = จ่ายครบก้อน · ชั้นที่ไม่มีคน → กระเป๋ากลาง
            </div>
            {{-- ช่องชั้นสร้างฝั่งเซิร์ฟเวอร์ (Blade) — JS พัง/โหลดไม่ขึ้น ฟอร์มก็ยังส่งตารางชั้นครบ ไม่ถูกล้างเงียบๆ
                 Alpine ใช้แค่คำนวณผลรวมสด (x-model ผูกค่ากับ levels[i]) --}}
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:10px;">
                @for($i = 0; $i < $maxLevels; $i++)
                    <div>
                        <label for="gs-level-{{ $i }}" style="display:block; font-size:12px; font-weight:700; margin-bottom:4px;">ชั้น {{ $i + 1 }}</label>
                        <input id="gs-level-{{ $i }}" type="number" step="0.01" min="0" max="100" name="levels[{{ $i }}]" class="tp-input"
                               value="{{ $initLevels[$i] }}" x-model.number="levels[{{ $i }}]" :disabled="clearLevels" style="width:100%; min-height:44px;">
                    </div>
                @endfor
            </div>
            @error('levels')
                <div style="margin-top:8px; font-size:12px; color:var(--tr-danger);"><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
            @enderror
            <label style="display:inline-flex; align-items:center; gap:10px; min-height:44px; cursor:pointer; margin-top:8px;">
                <input type="checkbox" name="clear_levels" value="1" x-model="clearLevels" @checked(old('clear_levels'))>
                <span style="font-size:12.5px;">ล้างตารางชั้น — ไม่จ่ายผังผู้บริหาร ค่าบริหารสายงานทั้งก้อนเข้ากระเป๋ากลาง</span>
            </label>
            <div style="margin-top:10px; font-size:13px; font-weight:700;" :style="{ color: levelsSum() > 0 ? 'var(--tr-success)' : 'var(--tr-danger)' }">
                ผลรวมสัดส่วน <span x-text="fmt(levelsSum())"></span> · ชั้น 1 ได้ <span x-text="fmt(levelsSum() > 0 ? (levels[0] || 0) * 100 / levelsSum() : 0)"></span>% ของก้อน
            </div>
            <div style="margin-top:6px; font-size:12px; color:var(--ink2);">
                ตัวอย่าง GP 100 บาท: ค่าบริหารสายงาน <span x-text="fmt(parts.management_percent || 0)"></span> บาท → ชั้น 1 ได้ <span x-text="fmt(levelsSum() > 0 ? (parts.management_percent || 0) * (levels[0] || 0) / levelsSum() : 0)"></span> บาท
            </div>
        </div>

        <div style="position:sticky; bottom:12px; z-index:20;">
            <button type="submit" class="tp-btn tp-btn-primary" style="min-height:48px; width:100%;" :disabled="Math.abs(partsSum() - 100) >= 0.001 || (levelsSum() <= 0 && !clearLevels)">
                <i class="fas fa-save"></i> บันทึกการแบ่งค่า GP
            </button>
        </div>
    </form>

    {{-- ออเดอร์ที่ cron แบ่งไม่สำเร็จ (gp_split_attempts) --}}
    @if($stuckOrders->isNotEmpty())
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:6px;"><i class="fas fa-triangle-exclamation" style="color:var(--tr-warning);"></i> ออเดอร์ที่แบ่ง GP ไม่สำเร็จ ({{ $stuckOrders->count() }})</div>
            <div style="font-size:12px; color:var(--ink2); margin-bottom:12px;">
                ระบบลองแบ่งใหม่ทุกรอบ cron · ล้มครบ {{ \App\Services\GpSplitService::ATTEMPT_BACKOFF_AFTER }} ครั้งขึ้นไป → เว้นช่วง (จำนวนครั้ง × 1 ชั่วโมง) ก่อนลองใหม่ ไม่ให้ค้างหัวคิว
            </div>
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:13px; min-width:640px;">
                    <thead>
                        <tr style="text-align:left; color:var(--ink2);">
                            <th style="padding:8px;">ออเดอร์</th>
                            <th style="padding:8px; text-align:right;">ล้ม (ครั้ง)</th>
                            <th style="padding:8px;">ลองล่าสุด</th>
                            <th style="padding:8px;">ลองใหม่ได้</th>
                            <th style="padding:8px;">ข้อผิดพลาดล่าสุด</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($stuckOrders as $stuck)
                            <tr style="border-top:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent);">
                                <td style="padding:8px;">
                                    @if($stuck->order_number && \Illuminate\Support\Facades\Route::has('admin.ecommerce.orders.show'))
                                        <a href="{{ route('admin.ecommerce.orders.show', $stuck->order_id) }}" style="color:var(--accent2); font-weight:700;">#{{ $stuck->order_number }}</a>
                                    @else
                                        #{{ $stuck->order_number ?? $stuck->order_id }}
                                    @endif
                                </td>
                                <td style="padding:8px; text-align:right; font-weight:700;">{{ number_format((int) $stuck->attempts) }}</td>
                                <td style="padding:8px;">{{ $stuck->last_attempt_at ? \Illuminate\Support\Carbon::parse($stuck->last_attempt_at)->format('d/m/Y H:i') : '—' }}</td>
                                <td style="padding:8px;">{{ $stuck->next_attempt_at ? \Illuminate\Support\Carbon::parse($stuck->next_attempt_at)->format('d/m/Y H:i') : 'รอบถัดไป' }}</td>
                                <td style="padding:8px; font-size:12px; color:var(--ink2); overflow-wrap:anywhere; max-width:420px;">{{ \Illuminate\Support\Str::limit((string) $stuck->last_error, 200) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ประวัติการแบ่ง --}}
    <div class="tp-card" style="padding:20px;">
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; margin-bottom:14px;">
            <div class="tp-section-h"><i class="fas fa-list" style="color:var(--accent2);"></i> ส่วนแบ่งล่าสุด</div>
            <a href="{{ route('admin.pricing.gp-split.payouts') }}" class="tp-btn tp-btn-sm" style="min-height:44px;"><i class="fas fa-magnifying-glass"></i> ดูทั้งหมด / กรอง / ส่งออก CSV</a>
        </div>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:13px; min-width:640px;">
                <thead>
                    <tr style="text-align:left; color:var(--ink2);">
                        <th style="padding:8px;">ออเดอร์</th>
                        <th style="padding:8px;">ส่วน</th>
                        <th style="padding:8px;">ผู้รับ</th>
                        <th style="padding:8px; text-align:right;">GP ออเดอร์</th>
                        <th style="padding:8px; text-align:right;">จำนวนเงิน</th>
                        <th style="padding:8px;">สถานะ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recent as $row)
                        <tr style="border-top:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent);">
                            <td style="padding:8px;">#{{ $row->order->order_number ?? $row->order_id ?? '—' }}</td>
                            <td style="padding:8px;">{{ $row->roleLabel() }}</td>
                            <td style="padding:8px;">{{ $row->user ? '#'.$row->user_id.' '.$row->user->name : '—' }}</td>
                            <td style="padding:8px; text-align:right;">฿{{ number_format((float) $row->gp_amount, 2) }}</td>
                            <td style="padding:8px; text-align:right; font-weight:700;">฿{{ number_format((float) $row->amount, 2) }}</td>
                            <td style="padding:8px;">
                                {{ ['paid' => 'โอนแล้ว', 'retained' => 'แพลตฟอร์มเก็บ', 'central' => 'กระเป๋ากลาง', 'reversed' => 'ดึงคืนแล้ว'][$row->status] ?? $row->status }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="padding:24px; text-align:center; color:var(--ink2);">ยังไม่มีออเดอร์ที่แบ่ง GP</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:12px;">{{ $recent->links('components.royal.pagination') }}</div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // ถามยืนยันด้วยหน้าต่างกลาง (data-confirm) ก่อนทำรายการที่สั่งจาก JS
    function trAsk(text, run) {
        const f = document.createElement('form');
        f.dataset.confirm = text;
        f.hidden = true;
        f.addEventListener('submit', (e) => { e.preventDefault(); f.remove(); run(); });
        document.body.appendChild(f);
        f.requestSubmit();
    }
</script>
<script>
    const GP_USER_SEARCH_URL = @js(route('admin.pricing.gp-split.users'));

    /**
     * ข้อความผิดพลาดตาม HTTP status ของการค้นหาผู้ใช้
     */
    function gpUserSearchError(status) {
        if (status === 401 || status === 419) return 'เซสชันหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่';
        if (status === 403) return 'ไม่มีสิทธิ์ค้นหาผู้ใช้';
        if (status === 429) return 'ค้นหาถี่เกินไป รอสักครู่แล้วลองใหม่';
        return 'ค้นหาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
    }

    /**
     * สถานะช่องค้นหาผู้ใช้ 1 ช่อง (CEO หรือ ฝ่ายบริหาร)
     * - หน่วง 300ms หลังพิมพ์ · Enter = ค้นทันที
     * - ผลที่ตอบกลับช้ากว่าคำค้นล่าสุดถูกทิ้ง (เลขลำดับ seq) + ยกเลิกคำขอเดิมด้วย AbortController
     * - timer / controller / seq เก็บใน closure ไม่ใส่ใน state ของ Alpine (proxy ทำให้ abort() พัง)
     */
    function gpUserSearch(url) {
        let timer = null;
        let ctrl = null;
        let seq = 0;
        // ตัดคำขอที่ค้างอยู่ทั้งหมด — ผลที่มาทีหลังจะถูกทิ้ง
        const cancel = () => {
            clearTimeout(timer);
            seq++;
            if (ctrl) {
                ctrl.abort();
                ctrl = null;
            }
        };

        return {
            q: '',
            results: [],
            searchedQ: null, // คำค้นที่ results ชุดปัจจุบันเป็นของมัน (null = ยังไม่มีผลของคำค้นนี้)
            loading: false,
            error: '',
            open: false,
            onInput() {
                cancel();
                const q = this.q.trim();
                this.error = '';
                this.searchedQ = null;
                this.open = q.length > 0;
                if (q.length < 2) {
                    this.loading = false;
                    this.results = [];
                    return;
                }
                this.loading = true;
                timer = setTimeout(() => this.run(), 300);
            },
            reopen() {
                const q = this.q.trim();
                if (q.length < 2) return;
                if (this.searchedQ === q) {
                    this.open = true;
                } else {
                    this.run();
                }
            },
            close() {
                cancel();
                this.loading = false;
                this.open = false;
            },
            reset() {
                this.close();
                this.q = '';
                this.results = [];
                this.searchedQ = null;
                this.error = '';
            },
            async run() {
                const q = this.q.trim();
                if (q.length < 2) {
                    this.open = q.length > 0;
                    return;
                }
                cancel();
                const mySeq = seq;
                const myCtrl = new AbortController();
                ctrl = myCtrl;
                const killer = setTimeout(() => myCtrl.abort(), 15000);
                this.loading = true;
                this.error = '';
                this.open = true;
                try {
                    const res = await fetch(url + '?q=' + encodeURIComponent(q), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        signal: myCtrl.signal,
                    });
                    const json = res.ok ? await res.json() : null;
                    if (mySeq !== seq) return;
                    if (!json || json.success !== true) {
                        this.results = [];
                        this.error = gpUserSearchError(res.status);
                        return;
                    }
                    this.results = Array.isArray(json.data) ? json.data : [];
                    this.searchedQ = q;
                } catch (e) {
                    if (mySeq !== seq) return; // ถูกยกเลิกเพราะพิมพ์ต่อ/เลือกแล้ว/ปิดรายการ
                    this.results = [];
                    this.error = e && e.name === 'AbortError'
                        ? 'ค้นหานานเกินไป กรุณาลองใหม่อีกครั้ง'
                        : 'ค้นหาไม่สำเร็จ กรุณาตรวจการเชื่อมต่อแล้วลองใหม่';
                } finally {
                    clearTimeout(killer);
                    if (mySeq === seq) {
                        this.loading = false;
                        ctrl = null;
                    }
                }
            },
        };
    }

    function gpSplitForm() {
        return {
            parts: {
                platform_percent: Number(@js((float) old('platform_percent', $config['platform_percent']))),
                ceo_percent: Number(@js((float) old('ceo_percent', $config['ceo_percent']))),
                keymen_percent: Number(@js((float) old('keymen_percent', $config['keymen_percent']))),
                management_percent: Number(@js((float) old('management_percent', $config['management_percent']))),
            },
            levels: @js($initLevels),
            // ติ๊ก "ล้างตารางชั้น" (clear_levels) — ช่องชั้นถูกปิด ปุ่มบันทึกกดได้แม้ผลรวมเป็น 0
            clearLevels: @js((bool) old('clear_levels')),

            // ตารางบทบาท (2026-12-20): 1 คน = 1 แถว · roles = ที่ติ๊กอยู่ในหน้า · saved = ค่าที่บันทึกอยู่
            rows: @js($roleRows).map(r => ({ ...r, flash: false })),
            zoneOpen: @js($zoneOpenToAll),
            zoneOpenSaved: @js(\App\Services\ZoneMapService::configuredOpenToAll()),
            notice: '',
            search: { add: gpUserSearch(GP_USER_SEARCH_URL) },

            roleLabel(role) {
                return { ceo: 'CEO', keyman: 'คีย์แมน GP', zone: 'ผู้จัดการเขต' }[role] || role;
            },
            findRow(id) {
                return this.rows.find(r => r.id === id) || null;
            },
            ceoRow() {
                return this.rows.find(r => r.roles.ceo) || null;
            },
            countRole(role) {
                return this.rows.filter(r => r.roles[role]).length;
            },
            // ค่าที่ส่งไปบันทึก: ceo = ไอดีเดียว · keyman / zone = ไอดีคั่นจุลภาค
            idsText(role) {
                return this.rows.filter(r => r.roles[role]).map(r => r.id).join(', ');
            },
            label(r) {
                return '#' + r.id + ' ' + (r.found === false ? '(ไม่พบผู้ใช้)' : (r.name || ''));
            },
            initial(r) {
                return (String(r.name || '?').trim().charAt(0) || '?').toUpperCase();
            },
            isDirty(r) {
                return ['ceo', 'keyman', 'zone'].some(k => !!r.roles[k] !== !!r.saved[k]);
            },
            anyDirty() {
                return this.zoneOpen !== this.zoneOpenSaved
                    || this.rows.some(r => this.isDirty(r))
                    || this.removedSaved.length > 0;
            },
            // แถวที่ลบไปแล้วแต่ยังมีสิทธิ์ที่บันทึกอยู่ (ยังนับว่าแก้แล้วยังไม่บันทึก)
            removedSaved: [],

            // ติ๊ก/เอาติ๊กออก: เอาสิทธิ์ที่บันทึกไว้ออก = ยืนยันก่อน · ติ๊ก CEO คนใหม่ = ยืนยันย้าย CEO จากคนเดิม
            toggleRole(r, role, ev) {
                const on = !r.roles[role];
                if (!on && r.saved[role]) {
                    ev.preventDefault();
                    trAsk('เอาสิทธิ์ "' + this.roleLabel(role) + '" ของ ' + this.label(r) + ' ออก?\n' + this.loseText(role) + '\n(มีผลเมื่อกดบันทึก)', () => { r.roles[role] = false; });
                    return;
                }
                if (on && role === 'ceo') {
                    const old = this.ceoRow();
                    if (old && old !== r) {
                        ev.preventDefault();
                        trAsk('CEO มีได้ 1 คน — ย้าย CEO จาก ' + this.label(old) + ' ไปเป็น ' + this.label(r) + '?\n(มีผลเมื่อกดบันทึก)', () => { old.roles.ceo = false; r.roles.ceo = true; });
                        return;
                    }
                }
                r.roles[role] = on;
            },
            loseText(role) {
                return {
                    ceo: 'จะไม่ได้ส่วน CEO ของ GP อีก (ส่วนนี้เข้ากระเป๋ากลางถ้าไม่มี CEO)',
                    keyman: 'จะไม่ได้ส่วนแบ่งคีย์แมนของ GP อีก',
                    zone: 'จะจองเขต/ปักหมุดไม่ได้ (ยกเว้นตอนเปิดให้ทุกคน) และเขตที่จองไว้จะซ่อนจากแผนที่เมื่อปิดการเปิดให้ทุกคน',
                }[role] || '';
            },
            removeRow(r) {
                const had = ['ceo', 'keyman', 'zone'].filter(k => r.roles[k] || r.saved[k]);
                const drop = () => {
                    if (['ceo', 'keyman', 'zone'].some(k => r.saved[k])) this.removedSaved.push(r.id);
                    this.rows = this.rows.filter(x => x !== r);
                };
                if (had.length) trAsk('ลบ ' + this.label(r) + ' ออกจากตาราง?\nจะเอาสิทธิ์ออก: ' + had.map(k => this.roleLabel(k)).join(', ') + '\n(มีผลเมื่อกดบันทึก)', drop);
                else drop();
            },
            // เพิ่มจากผลค้นหา: มีแล้ว = กระพริบแถวเดิม · ไม่มี = เพิ่มแถวใหม่ยังไม่มีบทบาท (ให้แอดมินติ๊กเอง)
            addRow(u) {
                this.search.add.reset();
                let r = this.findRow(u.id);
                if (r) {
                    this.notice = this.label(r) + ' อยู่ในตารางแล้ว';
                } else {
                    const back = this.removedSaved.includes(u.id);
                    this.removedSaved = this.removedSaved.filter(id => id !== u.id);
                    r = { ...u, roles: { ceo: false, keyman: false, zone: false }, saved: { ceo: false, keyman: false, zone: false }, flash: false };
                    if (back) r.saved = { ...r.saved, ...(this.savedOf[u.id] || {}) };
                    this.rows.push(r);
                    this.notice = 'เพิ่ม ' + this.label(r) + ' แล้ว — ติ๊กบทบาทที่ต้องการในแถว';
                }
                r = this.findRow(u.id);
                r.flash = true;
                setTimeout(() => { const x = this.findRow(u.id); if (x) x.flash = false; }, 2000);
            },
            // บทบาทที่บันทึกอยู่ของแต่ละไอดี (ไว้คืนค่า saved ตอนลบแถวแล้วเพิ่มกลับ)
            savedOf: Object.fromEntries(@js($roleRows).map(r => [r.id, r.saved])),

            perKeymanPercent() {
                const n = this.countRole('keyman');
                return n ? (Number(this.parts.keymen_percent) || 0) / n : 0;
            },
            // คอลัมน์ "ได้อะไรตอนนี้" — คิดสดจากที่ติ๊กอยู่ + % ที่กรอกอยู่ในฟอร์ม
            gets(r) {
                const out = [];
                if (r.found === false) out.push({ icon: 'fa-triangle-exclamation', text: 'ไม่พบผู้ใช้ — ลบแถวนี้ก่อนบันทึก', tone: 'bad' });
                if (r.blocked && (r.roles.ceo || r.roles.keyman || r.roles.zone)) out.push({ icon: 'fa-ban', text: 'บัญชีถูกระงับ — บันทึกไม่ได้ เอาติ๊กออกก่อน', tone: 'bad' });
                let pct = 0;
                if (r.roles.ceo) pct += Number(this.parts.ceo_percent) || 0;
                if (r.roles.keyman) pct += this.perKeymanPercent();
                if (r.roles.ceo || r.roles.keyman) {
                    const why = [r.roles.ceo ? 'CEO ' + this.fmt(this.parts.ceo_percent) + '%' : null,
                        r.roles.keyman ? 'คีย์แมน ' + this.fmt(this.perKeymanPercent()) + '%' : null].filter(Boolean).join(' + ');
                    out.push({ icon: 'fa-coins', text: 'ได้ ' + this.fmt(pct) + '% ของ GP ทุกออเดอร์ (' + why + ')', tone: 'ok' });
                }
                const canZone = r.roles.zone || this.zoneOpen;
                if (r.roles.zone) {
                    out.push({ icon: 'fa-map-location-dot', text: 'จองเขตได้ · จองอยู่ ' + r.zone_claims + ' อำเภอ' + (r.zone_profile ? '' : ' · ยังไม่ได้สมัครบนแผนที่'), tone: 'ok' });
                    out.push(r.appointment
                        ? { icon: 'fa-file-signature', text: 'หนังสือแต่งตั้ง ' + (r.appointment.no || '') + (r.appointment.active ? '' : ' (ถูกเพิกถอน)'), tone: r.appointment.active ? 'ok' : 'warn' }
                        : { icon: 'fa-file-circle-question', text: 'ยังไม่มีหนังสือแต่งตั้ง', tone: '' });
                } else if (r.zone_claims > 0 || r.zone_profile) {
                    out.push(canZone
                        ? { icon: 'fa-map-location-dot', text: 'จองเขตได้เพราะเปิดให้ทุกคน · จองอยู่ ' + r.zone_claims + ' อำเภอ · ออกหนังสือแต่งตั้งไม่ได้', tone: 'warn' }
                        : { icon: 'fa-eye-slash', text: 'มีเขตที่จองไว้ ' + r.zone_claims + ' อำเภอ แต่ซ่อนจากแผนที่ (ไม่ได้ติ๊กผู้จัดการเขต)', tone: 'warn' });
                }
                if (r.paid_total > 0) out.push({ icon: 'fa-wallet', text: 'ได้รับ GP แล้วรวม ฿' + Number(r.paid_total).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }), tone: '' });
                if (!r.roles.ceo && !r.roles.keyman && !r.roles.zone && r.found !== false && !(r.zone_claims > 0 || r.zone_profile)) {
                    out.push({ icon: 'fa-circle-minus', text: 'ยังไม่มีบทบาท — ติ๊กบทบาท หรือแถวนี้จะหายไปหลังบันทึก', tone: '' });
                }
                return out;
            },
            // บรรทัดรองใต้ชื่อ: รหัสสมาชิก · อีเมล (· เบอร์ ในรายการผลค้นหา)
            userSub(u, withPhone) {
                const parts = [u.member_code, u.email];
                if (withPhone) parts.push(u.phone);
                return parts.filter(Boolean).join(' · ');
            },
            typeLabel(type) {
                return { business: 'นักธุรกิจ', consumer: 'ผู้บริโภค' }[type] || '';
            },

            partsSum() {
                return Object.values(this.parts).reduce((s, v) => s + (Number(v) || 0), 0);
            },
            levelsSum() {
                return this.levels.reduce((s, v) => s + (Number(v) || 0), 0);
            },
            fmt(v) {
                return (Math.round((Number(v) || 0) * 100) / 100).toLocaleString('th-TH', { maximumFractionDigits: 2 });
            },
        };
    }
</script>
@endpush
