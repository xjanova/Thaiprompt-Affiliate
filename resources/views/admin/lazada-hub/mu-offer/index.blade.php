@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'แม่หมอเสนอสินค้า')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     Lazada Hub — ตั้งค่าการเสนอสินค้าของบอทแม่หมอ
     เปิด/ปิดรายจุด + หน่วงเวลาก่อนส่ง (นาที)
     ════════════════════════════════════════════════════════════ --}}
<x-royal.page-header title="แม่หมอเสนอสินค้า" icon="fa-wand-magic-sparkles" sub="เลือกว่าใครจะได้การ์ดสินค้าบ้าง และรอกี่นาทีก่อนส่ง — มีผลทันทีทั้งเฟซบุ๊กและไลน์" />

<div class="space-y-4 md:space-y-5">

    @if($errors->any())<div class="tr-card ![border-left:4px_solid_var(--tr-danger)] !text-[.88rem] !text-tr-ink p-5"><i class="fas fa-triangle-exclamation [color:var(--tr-danger)]"></i> {{ $errors->first() }}</div>@endif

    {{-- คลังของ — ตั้งค่าสวยแค่ไหนก็ไร้ผลถ้าไม่มีของ --}}
    <div class="tr-card flex !items-center !gap-[18px] !flex-wrap p-5" style="{{ $pool['sendable'] < 10 ? 'border-left:4px solid var(--tr-warning);' : '' }};">
        <div>
            <div class="text-tr-muted text-xs font-semibold">ของสายมูที่ส่งได้จริง</div>
            <div class="tr-num text-[1.5rem] font-extrabold text-tr-ink">{{ number_format($pool['sendable']) }} <span class="text-tr-muted text-[.8rem] font-semibold">/ {{ number_format($pool['total']) }} ชิ้น</span></div>
        </div>
        <div class="flex gap-[6px] flex-wrap">
            @forelse($pool['groups'] as $group => $n)
                <span class="tr-pill ![background:var(--surf)] !text-tr-muted !text-xs">{{ $group }} · {{ $n }}</span>
            @empty
                <span class="text-tr-muted text-[.8rem]">ยังไม่มีของติดป้ายสายมู</span>
            @endforelse
        </div>
        @if($pool['sendable'] < 10)
            <div class="[color:var(--tr-warning)] text-[.8rem] flex-1 min-w-[220px]">
                <i class="fas fa-triangle-exclamation"></i> ของน้อยเกินไป — ลูกค้าจะเห็นของวนซ้ำ
                <a class="[color:var(--deep1)]" href="{{ route('admin.lazada-hub.catalog.import') }}">นำเข้าเพิ่ม</a>
            </div>
        @endif
    </div>

    <form class="flex flex-col gap-[18px]" method="POST" action="{{ route('admin.lazada-hub.mu-offer.update') }}">
        @csrf
        @method('PUT')

        {{-- สวิตช์ใหญ่ --}}
        <div class="tr-card flex !items-center !gap-[14px] !flex-wrap p-5" style="border-left:4px solid {{ $masterEnabled ? 'var(--tr-success)' : 'var(--ink2)' }};">
            <label class="flex items-center gap-[10px] cursor-pointer">
                <input type="hidden" name="enabled" value="0">
                <input class="w-[20px] h-[20px] [accent-color:var(--tr-success)] cursor-pointer" type="checkbox" name="enabled" value="1" @checked($masterEnabled)>
                <span class="font-extrabold text-tr-ink text-[1rem]">เปิดระบบเสนอสินค้า</span>
            </label>
            <span class="text-tr-muted text-[.82rem]">ปิดตัวนี้ = ไม่ส่งการ์ดให้ใครเลย ไม่ว่าจะติ๊กจุดไหนไว้</span>
        </div>

        {{-- จุดยิง --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_16px]">
                <div class="font-bold text-tr-ink"><i class="fas fa-bullseye [color:var(--deep1)]"></i> ส่งให้ใครบ้าง</div>
                <p class="text-tr-muted text-[.8rem] [margin:4px_0_0]">ติ๊ก = ส่ง · ช่องนาที = รอกี่นาทีหลังเหตุการณ์ถึงจะส่ง (0 = ส่งทันที)</p>
            </div>

            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr>
                        <th></th>
                        <th>เหตุการณ์</th>
                        <th class="text-center">หน่วงก่อนส่ง</th>
                        <th class="num">ส่งไปแล้ว (7 วัน)</th>
                    </tr></thead>
                    <tbody>
                    @foreach($triggers as $key => $meta)
                        @php
                            // จุดยิงที่ปิดรายจุดไม่ได้ (ลูกค้าถามหาของเอง) — ติ๊กค้างไว้เสมอ
                            $locked = ! empty($meta['always_on']);
                            $on = $locked || in_array($key, $enabledList, true);
                            $stat = $stats[$key] ?? ['cards' => 0, 'people' => 0];
                        @endphp
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]" style="{{ $on ? '' : 'opacity:.55;' }};">
                            <td>
                                @if($locked)
                                    {{-- ปิดไม่ได้ — ห้ามใส่ hidden คู่: ถ้าโพสต์ค่ากลับไปด้วย
                                         เงื่อนไข "ไม่ติ๊กอะไรเลย = ปิดสวิตช์ใหญ่" ในคอนโทรลเลอร์จะไม่มีวันเป็นจริง
                                         ⇒ ฝั่งคอนโทรลเลอร์เติม ALWAYS_ON_TRIGGERS ให้เองหลังเช็คว่าง --}}
                                    <input class="w-[19px] h-[19px] [accent-color:var(--tr-success)] [cursor:not-allowed] [opacity:.75]" type="checkbox" checked disabled title="ปิดรายจุดไม่ได้ — ปิดได้ที่สวิตช์ใหญ่ทางเดียว"
>
                                @else
                                    <input class="w-[19px] h-[19px] [accent-color:var(--tr-success)] cursor-pointer" type="checkbox" name="triggers[]" value="{{ $key }}" @checked($on)
>
                                @endif
                            </td>
                            <td data-label="เหตุการณ์">
                                <div class="font-bold text-tr-ink">
                                    <i class="fas {{ $meta['icon'] }} [color:var(--deep1)] w-[16px]"></i> {{ $meta['label'] }}
                                </div>
                                <div class="text-tr-muted text-[.75rem] mt-[2px]">{{ $meta['hint'] }}</div>
                            </td>
                            <td class="text-center whitespace-nowrap" data-label="หน่วงก่อนส่ง">
                                @if($locked)
                                    {{-- ลูกค้าถามเอง = ต้องตอบเดี๋ยวนั้น หน่วงไม่ได้
                                         (input ที่ disabled ไม่โพสต์ค่า → คอนโทรลเลอร์บันทึกเป็น 0 ให้เอง) --}}
                                    <span class="text-tr-muted text-[.78rem] font-semibold">ทันที</span>
                                @else
                                    <input type="number" name="delays[{{ $key }}]" value="{{ $delays[$key] ?? 0 }}"
                                           min="0" max="1440" class="tr-input tr-num !w-[74px] !text-center">
                                    <span class="text-tr-muted text-xs">นาที</span>
                                @endif
                            </td>
                            <td data-label="ส่งไปแล้ว (7 วัน)" class="num text-tr-muted text-[.78rem]">
                                @if($stat['cards'] > 0)
                                    {{ number_format($stat['cards']) }} ใบ<br>
                                    <span class="text-xs">{{ number_format($stat['people']) }} คน</span>
                                @else
                                    <span class="[opacity:.6]">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            @if(($stats[\App\Models\FortuneProductOffer::TRIGGER_GESTURE]['cards'] ?? 0) > 0)
                <div class="text-tr-muted [padding:10px_16px] text-[.75rem] [border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                    <i class="fas fa-clock-rotate-left"></i> ก่อนหน้านี้ทั้ง 3 ท่ารวมเป็นรายการเดียว — ประวัติเดิม
                    {{ number_format($stats[\App\Models\FortuneProductOffer::TRIGGER_GESTURE]['cards']) }} ใบ /
                    {{ number_format($stats[\App\Models\FortuneProductOffer::TRIGGER_GESTURE]['people']) }} คน จึงยังไม่แยกท่า
                </div>
            @endif
        </div>

        {{-- เพดาน --}}
        <div class="tr-card p-5">
            <div class="font-bold text-tr-ink mb-[4px]"><i class="fas fa-gauge-high [color:var(--deep1)]"></i> เพดานความถี่</div>
            <p class="text-tr-muted text-[.8rem] [margin:0_0_14px]">กันไม่ให้ลูกค้าคนเดียวโดนยิงรัว — ลูกค้าที่ถามหาของเองไม่ติดเพดานพวกนี้</p>

            <div class="flex gap-[18px] flex-wrap items-end">
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">บอทเสนอเอง (ครั้ง/คน/วัน)</label>
                    <input type="number" name="daily_cap" value="{{ $dailyCap }}" min="0" max="20" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">0 = ไม่จำกัด</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ท้ายบิลที่จ่ายแล้ว (ครั้ง/คน/วัน)</label>
                    <input type="number" name="paid_end_cap" value="{{ $paidEndCap }}" min="0" max="20" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">โควตาแยก ไม่ให้ของฟรีมาแย่ง</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ลูกค้าบอกรำคาญ → เงียบ (วัน)</label>
                    <input type="number" name="mute_days" value="{{ $muteDays }}" min="1" max="365" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">“ไม่เอา” เฉยๆ ยังส่งอยู่</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">โหมดช้อปหลังเห็นการ์ด (ชม.)</label>
                    <input type="number" name="shop_mode_hours" value="{{ $shopModeHours }}" min="0" max="168" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">คนที่เพิ่งเห็นการ์ด พิมพ์ “ราคา/เอา/อันไหน” = ถามเรื่องของ · 0 = ปิด</div>
                </div>
            </div>

            <p class="text-tr-muted text-[.75rem] [margin:14px_0_0] [line-height:1.6]">
                <i class="fas fa-circle-info [color:var(--deep1)]"></i>
                ในโหมดช้อป บอทจะเห็นชื่อ–ราคา–ลิงก์ของจริงที่เพิ่งเสนอไป จึงตอบราคาได้ตรงและวางลิงก์ให้เองได้
                นอกโหมดนี้ใช้เกณฑ์เข้ม (ต้องมีคำว่าซื้อ/สั่ง/หาของ ชัดๆ) เพื่อไม่ให้บอทเด้งไปขายของกลางวงดูดวง
            </p>
        </div>

        <div class="flex gap-[10px] items-center flex-wrap">
            <button class="tr-btn tr-btn-primary !h-[42px]"><i class="fas fa-floppy-disk"></i> <span>บันทึกการตั้งค่า</span></button>
            <span class="text-tr-muted text-[.78rem]">ไม่ติ๊กเลยสักจุด = ระบบจะปิดสวิตช์ใหญ่ให้แทน (ไม่ใช่เปิดหมด)</span>
        </div>
    </form>

</div>
@endsection
