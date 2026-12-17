{{--
    หน้าแอดมิน "แบ่งค่า GP" (ธีม V4 นวลทองคำ)

    ตัวแปรจาก Admin\GpSplitSettingsController::index():
      $config          GpSplitService::config()
      $users           ผู้ใช้ที่ตั้งเป็น CEO/ฝ่ายบริหาร [id => User]
      $totals          ยอดที่แบ่งแล้วต่อบทบาท [role => {total, orders}]
      $centralBalance  ยอดในกระเป๋ากลาง
      $recent          ส่วนแบ่งล่าสุด (paginate)
      $configErrors    ข้อผิดพลาดของค่าตั้งปัจจุบัน
      $maxLevels       จำนวนชั้นสูงสุดของผังบริหารสายงาน
--}}
@extends('layouts.admin-v4')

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
        'keyman' => 'ฝ่ายบริหาร/คีย์แมน',
        'management' => 'ค่าบริหารสายงาน',
        'central' => 'กระเป๋ากลาง',
    ];
@endphp

@section('content')
<div x-data="gpSplitForm()" style="display:flex; flex-direction:column; gap:18px;">

    <div>
        <div style="font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px;">หลังบ้าน · การเงินแพลตฟอร์ม · แบ่งค่า GP</div>
        <h1 style="font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0;">แบ่งค่า GP 🧩</h1>
        <div style="font-size:12.5px; color:var(--ink2); margin-top:4px; max-width:720px;">
            GP คือค่าที่ร้านจ่าย (อยู่ในราคาสินค้า ลูกค้าไม่เห็น) — เมื่อออเดอร์ส่งสำเร็จ ระบบแบ่ง GP ตามสัดส่วนนี้แล้วโอนเข้ากระเป๋าผู้รับทันที
            ส่วนที่ไม่มีผู้รับคืนแพลตฟอร์มผ่านกระเป๋ากลาง · ผังบริหารสายงานแยกจากผังบริโภค (ที่คิดจาก PV ที่ร้านตั้ง)
        </div>
    </div>

    @if(session('success'))
        <div class="tp-card" style="padding:12px 16px; color:var(--tp-ok, #4f9e7e); font-weight:700;"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="tp-card" style="padding:12px 16px; color:var(--tp-bad, #d9534f); font-weight:700;"><i class="fas fa-triangle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="tp-card" style="padding:12px 16px; color:var(--tp-bad, #d9534f);">
            @foreach($errors->all() as $message)
                <div><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
            @endforeach
        </div>
    @endif
    @foreach($configErrors as $message)
        <div class="tp-card" style="padding:12px 16px; color:var(--tp-warn, #d99a2b);"><i class="fas fa-circle-exclamation"></i> ค่าตั้งปัจจุบัน: {{ $message }} — ระบบจะยังไม่แบ่ง GP จนกว่าจะแก้</div>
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
                <span style="font-weight:700;">เปิดการแบ่งค่า GP อัตโนมัติเมื่อออเดอร์ส่งสำเร็จ</span>
            </label>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px;">
                @foreach(['platform_percent' => 'แพลตฟอร์ม', 'ceo_percent' => 'CEO', 'keymen_percent' => 'ฝ่ายบริหาร/คีย์แมน', 'management_percent' => 'ค่าบริหารสายงาน'] as $field => $label)
                    <div>
                        <label for="gs-{{ $field }}" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">{{ $label }} (%)</label>
                        <input id="gs-{{ $field }}" type="number" step="0.01" min="0" max="100" name="{{ $field }}" class="tp-input"
                               x-model.number="parts.{{ $field }}" value="{{ old($field, $config[$field]) }}" required style="width:100%; min-height:44px;">
                    </div>
                @endforeach
            </div>
            <div style="margin-top:10px; font-size:13px; font-weight:700;" :style="Math.abs(partsSum() - 100) < 0.001 ? 'color:var(--tp-ok, #4f9e7e)' : 'color:var(--tp-bad, #d9534f)'">
                รวม <span x-text="fmt(partsSum())"></span>% <span x-show="Math.abs(partsSum() - 100) >= 0.001">— ต้องรวมได้ 100%</span>
            </div>
        </div>

        {{-- ผู้รับ --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-user-tie" style="color:var(--accent2);"></i> ผู้รับส่วนแบ่ง</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:14px;">
                <div>
                    <label for="gs-ceo" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ไอดีผู้ใช้ของ CEO</label>
                    <input id="gs-ceo" type="number" min="1" name="ceo_user_id" class="tp-input" value="{{ old('ceo_user_id', $config['ceo_user_id']) }}" placeholder="เช่น 1" style="width:100%; min-height:44px;">
                    <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">
                        @if($config['ceo_user_id'] && isset($users[$config['ceo_user_id']]))
                            ตอนนี้: #{{ $config['ceo_user_id'] }} {{ $users[$config['ceo_user_id']]->name }}
                        @else
                            ยังไม่ได้ตั้ง — ส่วนของ CEO เข้ากระเป๋ากลาง
                        @endif
                    </div>
                </div>
                <div>
                    <label for="gs-keymen" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ไอดีผู้ใช้ฝ่ายบริหาร/คีย์แมน (คั่นด้วยจุลภาค · แบ่งเท่ากัน)</label>
                    <input id="gs-keymen" type="text" name="keymen_user_ids" class="tp-input" value="{{ old('keymen_user_ids', implode(', ', $config['keymen_user_ids'])) }}" placeholder="เช่น 12, 34, 56" style="width:100%; min-height:44px;">
                    <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">
                        @forelse($config['keymen_user_ids'] as $id)
                            <span class="tp-pill tp-pill-soft" style="padding:3px 8px; margin:2px; display:inline-block;">#{{ $id }} {{ $users[$id]->name ?? 'ไม่พบผู้ใช้' }}</span>
                        @empty
                            ยังไม่ได้ตั้ง — ส่วนของฝ่ายบริหารเข้ากระเป๋ากลาง
                        @endforelse
                    </div>
                </div>
            </div>
            <div style="margin-top:14px;">
                <label for="gs-root" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">รากกลางผังผู้บริหาร (รหัสสมาชิก)</label>
                <input id="gs-root" type="text" name="management_root_code" maxlength="64" class="tp-input" value="{{ old('management_root_code', $rootMember?->member_code) }}" placeholder="เช่น MLMAB12CD34" style="width:100%; min-height:44px;">
                <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">
                    @if($rootMember)
                        ตอนนี้: {{ $rootMember->member_code }} {{ $rootMember->user?->name }}
                        @unless($rootMember->isBusiness()) <span style="color:var(--tp-bad, #d9534f);">(ยังไม่ใช่นักธุรกิจ — ไม่ถูกใช้เป็นราก)</span> @endunless
                    @else
                        ยังไม่ได้ตั้ง — นักธุรกิจที่หานักธุรกิจด้านบนไม่เจอจะอยู่บนสุดของผัง
                    @endif
                    · นักธุรกิจใหม่ที่สายผู้แนะนำไม่มีนักธุรกิจเลย (หรืออัปเกรดโดยไม่กรอกรหัส) ต่อใต้คนนี้ · ถ้าคนนี้ยังเป็นผู้บริโภค ระบบตั้งเป็นนักธุรกิจให้ตอนบันทึก
                </div>
            </div>
        </div>

        {{-- ผังบริหารสายงาน --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:6px;"><i class="fas fa-sitemap" style="color:var(--accent2);"></i> ผังบริหารสายงาน (สัดส่วนต่อชั้น)</div>
            <div style="font-size:12px; color:var(--ink2); margin-bottom:14px;">
                ไล่ผังผู้บริหาร (เฉพาะสมาชิกนักธุรกิจ) เหนือผู้ซื้อขึ้นไปทีละชั้น ไม่เกิน {{ $maxLevels }} ชั้น · ผู้ซื้อเป็นผู้บริโภค → ชั้น 1 = นักธุรกิจคนแรกบนสายผู้แนะนำ · ระบบแบ่งก้อนค่าบริหารสายงานตามสัดส่วนนี้ (หารด้วยผลรวม) ทุกชั้นมีคน = จ่ายครบก้อน · ชั้นที่ไม่มีคน → กระเป๋ากลาง
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:10px;">
                <template x-for="(v, i) in levels" :key="i">
                    <div>
                        <label :for="'gs-level-' + i" style="display:block; font-size:12px; font-weight:700; margin-bottom:4px;" x-text="'ชั้น ' + (i + 1)"></label>
                        <input :id="'gs-level-' + i" type="number" step="0.01" min="0" max="100" :name="'levels[' + i + ']'" class="tp-input" x-model.number="levels[i]" style="width:100%; min-height:44px;">
                    </div>
                </template>
            </div>
            <div style="margin-top:10px; font-size:13px; font-weight:700;" :style="levelsSum() > 0 ? 'color:var(--tp-ok, #4f9e7e)' : 'color:var(--tp-bad, #d9534f)'">
                ผลรวมสัดส่วน <span x-text="fmt(levelsSum())"></span> · ชั้น 1 ได้ <span x-text="fmt(levelsSum() > 0 ? (levels[0] || 0) * 100 / levelsSum() : 0)"></span>% ของก้อน
            </div>
            <div style="margin-top:6px; font-size:12px; color:var(--ink2);">
                ตัวอย่าง GP 100 บาท: ค่าบริหารสายงาน <span x-text="fmt(parts.management_percent || 0)"></span> บาท → ชั้น 1 ได้ <span x-text="fmt(levelsSum() > 0 ? (parts.management_percent || 0) * (levels[0] || 0) / levelsSum() : 0)"></span> บาท
            </div>
        </div>

        <div style="position:sticky; bottom:12px; z-index:20;">
            <button type="submit" class="tp-btn tp-btn-primary" style="min-height:48px; width:100%;" :disabled="Math.abs(partsSum() - 100) >= 0.001 || levelsSum() <= 0">
                <i class="fas fa-save"></i> บันทึกการแบ่งค่า GP
            </button>
        </div>
    </form>

    {{-- ประวัติการแบ่ง --}}
    <div class="tp-card" style="padding:20px;">
        <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-list" style="color:var(--accent2);"></i> ส่วนแบ่งล่าสุด</div>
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
                            <td style="padding:8px;">#{{ $row->order->order_number ?? $row->order_id }}</td>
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
        <div style="margin-top:12px;">{{ $recent->links() }}</div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function gpSplitForm() {
        return {
            parts: {
                platform_percent: Number(@js((float) old('platform_percent', $config['platform_percent']))),
                ceo_percent: Number(@js((float) old('ceo_percent', $config['ceo_percent']))),
                keymen_percent: Number(@js((float) old('keymen_percent', $config['keymen_percent']))),
                management_percent: Number(@js((float) old('management_percent', $config['management_percent']))),
            },
            levels: @js($initLevels),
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
