{{--
 | หลังร้าน: ปลายทางส่งต่อไลฟ์ (Facebook / YouTube / TikTok) + ค่าบริการ (ธีม V4)
 | ตัวแปรจาก Seller\LiveController@restream:
 |   $billing (LiveRestreamService::billingInfo), $destinations (LiveRestreamDestination[]), $defaultUrls
 |
 | ⚠️ คีย์สตรีมของร้านไม่ถูกส่งกลับมาที่หน้าเว็บ — แสดงแค่ 4 ตัวท้าย
 --}}
@extends('layouts.seller-v4')

@section('title', 'ส่งต่อไลฟ์ไปแพลตฟอร์มอื่น')

@php
    $platformLabels = ['facebook' => 'Facebook Live', 'youtube' => 'YouTube Live', 'tiktok' => 'TikTok Live', 'custom' => 'ปลายทางอื่น (RTMP)'];
    $passExpires = $billing['pass_expires_at'] ? \Illuminate\Support\Carbon::parse($billing['pass_expires_at'])->timezone(config('app.timezone')) : null;
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-kit.header title="ส่งต่อไลฟ์ไปแพลตฟอร์มอื่น" icon="📡" crumb="ร้านค้า · ไลฟ์สด"
                         subtitle="ไลฟ์ครั้งเดียวออกหลายที่ — ภาพจากไลฟ์ในแอปถูกส่งต่อไปยังบัญชี Facebook / YouTube / TikTok ของร้านเอง">
        <a href="{{ route('seller.live.index') }}" class="tp-btn tp-btn-sm">← ไลฟ์ทั้งหมด</a>
    </x-seller-kit.header>

    <x-seller-kit.errors />

    @if(! $billing['enabled'])
        <div class="tp-card" role="status" data-tour="shop.restream.off" style="padding:14px 18px; border-left:4px solid var(--tp-warn, #d9a441); font-size:13px; line-height:1.7;">
            <strong>บริการส่งต่อไลฟ์ยังไม่เปิดให้บริการ</strong> — เมื่อเปิดแล้วจะเพิ่มปลายทางได้จากหน้านี้
        </div>
    @else
        {{-- ค่าบริการ --}}
        <div class="tp-card" style="display:flex; flex-direction:column; gap:10px;" data-tour="shop.restream.billing">
            <div style="font-size:15px; font-weight:800;">💳 ค่าบริการ</div>
            <div style="font-size:13px; line-height:1.8;">
                @if($billing['mode'] === 'per_minute')
                    คิดตามเวลาที่ส่งต่อจริง <strong class="tp-num">฿{{ number_format((float) $billing['rate_per_minute'], 2) }}</strong> ต่อนาที ต่อ 1 ปลายทาง
                    — หักจากกระเป๋าเงินทุก {{ (int) $billing['block_minutes'] }} นาที ยอดไม่พอระบบจะหยุดส่งต่อเอง (ไลฟ์ในแอปยังอยู่)
                @elseif($billing['mode'] === 'pass')
                    ใช้แพ็กส่งต่อ <strong class="tp-num">฿{{ number_format((float) $billing['pass_price'], 2) }}</strong> ต่อ {{ (int) $billing['pass_days'] }} วัน ส่งต่อได้ไม่จำกัดเวลา
                @else
                    ช่วงนี้ส่งต่อได้ฟรี
                @endif
                <br>ส่งต่อพร้อมกันได้สูงสุด <span class="tp-num">{{ (int) $billing['max_targets'] }}</span> ปลายทางต่อไลฟ์
                · ยอดกระเป๋าเงิน <span class="tp-num">฿{{ number_format((float) $billing['wallet_balance'], 2) }}</span>
            </div>

            @if($billing['mode'] === 'pass')
                <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
                    @if($billing['has_pass'] && $passExpires)
                        <x-seller-kit.pill tone="ok">แพ็กใช้ได้ถึง {{ $passExpires->format('d/m/Y H:i') }}</x-seller-kit.pill>
                    @else
                        <x-seller-kit.pill tone="warn">ยังไม่มีแพ็ก</x-seller-kit.pill>
                    @endif
                    {{-- กันกดซ้ำ: ยืนยันแล้วปิดปุ่มทันที (กดยกเลิก = ปุ่มยังใช้ได้) --}}
                    <form method="POST" action="{{ route('seller.live.pass.buy') }}"
                          onsubmit="if (!confirm('ซื้อแพ็กส่งต่อไลฟ์ ฿{{ number_format((float) $billing['pass_price'], 2) }} โดยหักจากกระเป๋าเงินใช่ไหม?')) { return false; } this.querySelector('button').disabled = true;">
                        @csrf
                        <button type="submit" class="tp-btn tp-btn-primary">
                            {{ $billing['has_pass'] ? 'ต่ออายุแพ็ก' : 'ซื้อแพ็ก' }} ฿{{ number_format((float) $billing['pass_price'], 2) }}
                        </button>
                    </form>
                </div>
            @endif
        </div>

        {{-- ปลายทางที่บันทึกไว้ --}}
        <div class="tp-card" style="display:flex; flex-direction:column; gap:12px;" data-tour="shop.restream.list">
            <div style="font-size:15px; font-weight:800;">🎯 ปลายทางของร้าน</div>

            @forelse($destinations as $destination)
                <div class="tp-inset-sm" style="border-radius:14px; padding:12px; display:flex; flex-direction:column; gap:10px;" x-data="{ edit: false }">
                    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; gap:8px; align-items:center;">
                        <div style="min-width:0;">
                            <div style="font-weight:700; font-size:13.5px; overflow-wrap:anywhere;">{{ $destination->label }}</div>
                            <div style="font-size:12px; color:var(--ink2); overflow-wrap:anywhere;">
                                {{ $platformLabels[$destination->platform] ?? $destination->platform }} · คีย์ <code class="tp-num">{{ $destination->maskedKey() }}</code>
                            </div>
                        </div>
                        <div style="display:flex; gap:8px; align-items:center;">
                            <x-seller-kit.pill :tone="$destination->is_active ? 'ok' : 'muted'">{{ $destination->is_active ? 'ใช้งาน' : 'ปิดไว้' }}</x-seller-kit.pill>
                            <button type="button" class="tp-btn tp-btn-sm" @click="edit = !edit" x-text="edit ? 'ปิด' : 'แก้ไข'"></button>
                            <form method="POST" action="{{ route('seller.live.destinations.destroy', $destination->id) }}"
                                  onsubmit="return confirm(@js('ลบปลายทาง "'.$destination->label.'" ใช่ไหม?'));">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tp-btn tp-btn-sm" style="color:var(--tp-bad, #d9534f);">ลบ</button>
                            </form>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('seller.live.destinations.update', $destination->id) }}" x-show="edit" x-cloak
                          style="display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:10px; align-items:end;">
                        @csrf
                        @method('PUT')
                        <label style="font-size:11.5px; font-weight:700;">ชื่อเรียก
                            <input type="text" name="label" maxlength="100" value="{{ $destination->label }}" class="tp-input" style="margin-top:4px;">
                        </label>
                        <label style="font-size:11.5px; font-weight:700;">ที่อยู่เซิร์ฟเวอร์ (RTMP URL)
                            <input type="text" name="rtmp_url" maxlength="500" value="{{ $destination->rtmp_url }}" class="tp-input" style="margin-top:4px;" autocomplete="off">
                        </label>
                        <label style="font-size:11.5px; font-weight:700;">คีย์สตรีมใหม่ (เว้นว่าง = ใช้คีย์เดิม)
                            <input type="password" name="stream_key" maxlength="500" class="tp-input" style="margin-top:4px;" autocomplete="new-password">
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; font-weight:700;">
                            <input type="checkbox" name="is_active" value="1" @checked($destination->is_active) style="accent-color:var(--accent1); width:18px; height:18px;"> ใช้งานปลายทางนี้
                        </label>
                        <div><button type="submit" class="tp-btn tp-btn-primary">บันทึก</button></div>
                    </form>
                </div>
            @empty
                <x-seller-kit.empty icon="📡" title="ยังไม่มีปลายทาง" text="เพิ่มบัญชี Facebook / YouTube / TikTok ของร้านด้านล่าง แล้วเลือกปลายทางตอนกดเริ่มไลฟ์ในแอป" />
            @endforelse
        </div>

        {{-- เพิ่มปลายทาง --}}
        <form method="POST" action="{{ route('seller.live.destinations.store') }}" data-tour="shop.restream.add" class="tp-card"
              style="display:flex; flex-direction:column; gap:14px;"
              x-data="{ platform: @js(old('platform', 'facebook')), urls: @js($defaultUrls), saving: false }" @submit="saving = true">
            @csrf
            <div style="font-size:15px; font-weight:800;">＋ เพิ่มปลายทาง</div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px;">
                <label style="font-size:12.5px; font-weight:700;">แพลตฟอร์ม
                    <select name="platform" x-model="platform" class="tp-input" style="margin-top:6px;">
                        @foreach($platformLabels as $pKey => $pLabel)
                            <option value="{{ $pKey }}">{{ $pLabel }}</option>
                        @endforeach
                    </select>
                </label>
                <label style="font-size:12.5px; font-weight:700;">ชื่อเรียก
                    <input type="text" name="label" maxlength="100" value="{{ old('label') }}" placeholder="เช่น เพจร้าน" class="tp-input" style="margin-top:6px;">
                </label>
                <label style="font-size:12.5px; font-weight:700;">ที่อยู่เซิร์ฟเวอร์ (RTMP URL)
                    <input type="text" name="rtmp_url" maxlength="500" value="{{ old('rtmp_url') }}" class="tp-input" style="margin-top:6px;" autocomplete="off"
                           :placeholder="urls[platform] || 'rtmps://...'" :required="platform === 'custom'">
                </label>
                <label style="font-size:12.5px; font-weight:700;">คีย์สตรีม (Stream key) <span style="color:var(--tp-bad, #d9534f);">*</span>
                    <input type="password" name="stream_key" required maxlength="500" class="tp-input" style="margin-top:6px;" autocomplete="new-password">
                </label>
            </div>

            <div style="font-size:12px; color:var(--ink2); line-height:1.75;">
                <div x-show="platform === 'facebook'">Facebook: เปิด Live Producer › เลือก "ซอฟต์แวร์สตรีมมิง" › คัดลอก "คีย์สตรีม" (ติ๊ก "ใช้คีย์สตรีมถาวร" จะไม่ต้องวางใหม่ทุกครั้ง)</div>
                <div x-show="platform === 'youtube'" x-cloak>YouTube: เปิด YouTube Studio › ถ่ายทอดสด › แท็บ "สตรีม" › คัดลอก "คีย์สตรีม" (บัญชีต้องเปิดใช้การถ่ายทอดสดแล้ว)</div>
                <div x-show="platform === 'tiktok'" x-cloak>TikTok: ต้องเป็นบัญชีที่ TikTok เปิดสิทธิ์ไลฟ์ผ่านคีย์สตรีม (LIVE Studio / Stream key) — คัดลอกทั้ง Server URL และ Stream key มาวาง คีย์ของ TikTok เปลี่ยนทุกครั้งที่ไลฟ์</div>
                <div x-show="platform === 'custom'" x-cloak>ปลายทางอื่น: ใส่ที่อยู่ขึ้นต้นด้วย rtmp:// หรือ rtmps:// และคีย์สตรีมจากผู้ให้บริการ</div>
                <div style="margin-top:4px;">🔒 คีย์สตรีมถูกเข้ารหัสก่อนเก็บ และไม่แสดงซ้ำบนหน้าเว็บ</div>
            </div>

            <div><button type="submit" class="tp-btn tp-btn-primary" :disabled="saving">บันทึกปลายทาง</button></div>
        </form>
    @endif
</div>
@endsection
