{{--
    หน้าแอดมิน "ไลฟ์สดขายของ" (ธีม V4 นวลทองคำ)

    ตัวแปรจาก Admin\LiveAdminController::index():
      $values         ค่าตั้งทุกคีย์ของ LiveSettings::DEFAULTS [คีย์ => ค่า]
      $allowedStores  ร้านที่ได้สิทธิ์ไลฟ์ (โหมด allowlist) [id => VendorStore]
      $hasToken       มี API token ของ Cloudflare เก็บไว้แล้วหรือยัง (ไม่แสดงค่า)
      $configured     ข้อมูล Cloudflare ครบพอใช้งาน
      $sessions       ไลฟ์ทั้งหมด (paginate · กำลังไลฟ์ขึ้นก่อน)
      $stats          live_now / sessions_30d / sales_30d / restream_fee_30d
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'ไลฟ์สดขายของ')

@php
    $v = fn (string $field, string $key) => old($field, $values[$key]);
    $allowedIds = array_map('intval', (array) $values['live.allowed_store_ids']);
    $statusLabels = ['live' => '🔴 กำลังไลฟ์', 'scheduled' => 'ตั้งเวลาไว้', 'ended' => 'จบแล้ว', 'cancelled' => 'ยกเลิก'];
    $reasonLabels = ['host' => 'ร้านจบเอง', 'admin' => 'แอดมินสั่งจบ', 'max_duration' => 'ครบเวลาสูงสุด', 'host_timeout' => 'ร้านหลุดการเชื่อมต่อ', 'disabled' => 'ระบบไลฟ์ถูกปิด', 'stale' => 'ไม่ได้เริ่มตามนัด'];
@endphp

@section('content')
<div x-data="{ mode: @js((string) $v('restream_billing_mode', 'live.restream.billing_mode')), access: @js((string) $v('access_mode', 'live.access_mode')) }"
     style="display:flex; flex-direction:column; gap:18px;">

    <div>
        <div style="font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px;">หลังบ้าน · ร้านค้าออนไลน์ · ไลฟ์สด</div>
        <h1 style="font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0;">ไลฟ์สดขายของ 🎥</h1>
        <div style="font-size:12.5px; color:var(--ink2); margin-top:4px; max-width:760px;">
            ร้านเริ่มไลฟ์จากแอป ลูกค้าดูและสั่งซื้อได้ทั้งแอปและเว็บ · วิดีโอวิ่งผ่าน Cloudflare Stream · ส่งต่อไป Facebook / YouTube / TikTok ผ่านบัญชีของร้านเอง
        </div>
    </div>

    @if($errors->any())
        <div class="tp-card" role="alert" style="padding:12px 16px; color:var(--tp-bad, #d9534f);">
            @foreach($errors->all() as $message)
                <div><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
            @endforeach
        </div>
    @endif

    @if($values['live.enabled'] && ! $configured)
        <div class="tp-card" role="alert" style="padding:12px 16px; color:var(--tp-warn, #d99a2b);">
            <i class="fas fa-circle-exclamation"></i> ระบบเปิดอยู่แต่ข้อมูล Cloudflare Stream ยังไม่ครบ — ร้านจะเริ่มไลฟ์ไม่ได้
        </div>
    @endif

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px;">
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">กำลังไลฟ์ตอนนี้</div>
            <div style="font-size:22px; font-weight:800;">{{ number_format($stats['live_now']) }}</div>
        </div>
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">ไลฟ์ 30 วันล่าสุด</div>
            <div style="font-size:22px; font-weight:800;">{{ number_format($stats['sessions_30d']) }}</div>
        </div>
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">ยอดขายจากไลฟ์ 30 วัน</div>
            <div style="font-size:22px; font-weight:800;">฿{{ number_format($stats['sales_30d'], 2) }}</div>
        </div>
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">ค่าบริการส่งต่อ 30 วัน</div>
            <div style="font-size:22px; font-weight:800;">฿{{ number_format($stats['restream_fee_30d'], 2) }}</div>
        </div>
    </div>

    {{-- ปิดระบบขณะมีไลฟ์ออกอากาศอยู่ = ไลฟ์เหล่านั้นถูกจบและย้อนกลับไม่ได้ → ต้องยืนยันก่อน --}}
    <form method="POST" action="{{ route('admin.live.update') }}" style="display:flex; flex-direction:column; gap:18px;" autocomplete="off"
          @submit="if (@js((bool) $values['live.enabled']) && !$refs.enabled.checked && {{ (int) $stats['live_now'] }} > 0 && !confirm('ปิดระบบจะจบไลฟ์ที่กำลังออกอากาศ {{ (int) $stats['live_now'] }} รายการทันที ย้อนกลับไม่ได้ ยืนยันไหม?')) { $event.preventDefault(); }">
        @csrf

        {{-- เปิด/ปิดระบบ --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-power-off" style="color:var(--accent2);"></i> เปิดใช้งาน</div>

            <label style="display:flex; align-items:center; gap:10px; min-height:44px; cursor:pointer;">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" x-ref="enabled" @checked($v('enabled', 'live.enabled'))>
                <span style="font-weight:700;">เปิดระบบไลฟ์สด</span>
            </label>
            <div style="font-size:11.5px; color:var(--ink2); margin:0 0 12px 28px;">ปิด = ร้านสร้าง/เริ่มไลฟ์ไม่ได้ และหน้าไลฟ์ของลูกค้าแสดงว่ายังไม่เปิดบริการ · ราคาไลฟ์หยุดทันที และไลฟ์ที่ออกอากาศอยู่จะถูกจบภายใน 1 นาที</div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:14px;">
                <div>
                    <label for="lv-access" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ร้านที่ไลฟ์ได้</label>
                    <select id="lv-access" name="access_mode" x-model="access" class="tp-input" style="width:100%; min-height:44px;">
                        <option value="all">ทุกร้านที่ผ่านด่านหลังร้าน</option>
                        <option value="allowlist">เฉพาะร้านที่ระบุ (ช่วงทดลอง)</option>
                    </select>
                </div>
                <div x-show="access === 'allowlist'" x-cloak>
                    <label for="lv-stores" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ไอดีร้านที่อนุญาต (คั่นด้วยจุลภาค)</label>
                    <input id="lv-stores" type="text" name="allowed_store_ids" class="tp-input" style="width:100%; min-height:44px;"
                           value="{{ old('allowed_store_ids', implode(', ', $allowedIds)) }}" placeholder="เช่น 12, 34">
                    <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">
                        @forelse($allowedIds as $id)
                            <span class="tp-pill tp-pill-soft" style="padding:3px 8px; margin:2px; display:inline-block;">#{{ $id }} {{ $allowedStores[$id]->store_name ?? 'ไม่พบร้าน' }}</span>
                        @empty
                            ยังไม่ได้ระบุร้าน — โหมดนี้จะยังไม่มีร้านใดไลฟ์ได้
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- Cloudflare Stream --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:6px;"><i class="fas fa-cloud" style="color:var(--accent2);"></i> Cloudflare Stream</div>
            <div style="font-size:12px; color:var(--ink2); margin-bottom:14px;">
                Account ID อยู่ในหน้า Stream ของ Cloudflare · Customer code คือส่วน <code>customer-<strong>xxxx</strong>.cloudflarestream.com</code> ·
                API token ต้องมีสิทธิ์ <strong>Stream: Edit</strong>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:14px;">
                <div>
                    <label for="lv-cf-acc" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">Account ID</label>
                    <input id="lv-cf-acc" type="text" name="cf_account_id" maxlength="64" class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('cf_account_id', 'live.cf_account_id') }}">
                </div>
                <div>
                    <label for="lv-cf-code" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">Customer code</label>
                    <input id="lv-cf-code" type="text" name="cf_customer_code" maxlength="64" class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('cf_customer_code', 'live.cf_customer_code') }}">
                </div>
                <div>
                    <label for="lv-cf-token" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">API token</label>
                    <input id="lv-cf-token" type="password" name="cf_api_token" maxlength="255" class="tp-input" style="width:100%; min-height:44px;" autocomplete="new-password"
                           placeholder="{{ $hasToken ? 'บันทึกไว้แล้ว — เว้นว่างเพื่อใช้ค่าเดิม' : 'วาง token ที่นี่' }}">
                    <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">🔒 เข้ารหัสก่อนเก็บ และไม่แสดงค่ากลับ</div>
                </div>
            </div>
        </div>

        {{-- ขีดจำกัด --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-sliders" style="color:var(--accent2);"></i> ขีดจำกัดและการดูแล</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                <div>
                    <label for="lv-max" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ไลฟ์ได้นานสุด (นาที)</label>
                    <input id="lv-max" type="number" min="10" max="720" name="max_duration_minutes" required class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('max_duration_minutes', 'live.max_duration_minutes') }}">
                    <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">ครบแล้วระบบจบไลฟ์ให้เอง</div>
                </div>
                <div>
                    <label for="lv-keep" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">เก็บไฟล์อัดไว้ (วัน)</label>
                    <input id="lv-keep" type="number" min="1" max="365" name="recording_keep_days" required class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('recording_keep_days', 'live.recording_keep_days') }}">
                    <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">เกินกำหนดลบออกจาก Cloudflare อัตโนมัติ (ค่าเก็บคิดตามนาทีที่เก็บ)</div>
                </div>
                <div>
                    <label for="lv-rate" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">คอมเมนต์ได้ต่อคน (ครั้ง/นาที)</label>
                    <input id="lv-rate" type="number" min="1" max="120" name="comment_rate_per_minute" required class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('comment_rate_per_minute', 'live.comment_rate_per_minute') }}">
                </div>
            </div>
            <div style="margin-top:14px;">
                <label for="lv-words" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">คำต้องห้ามในคอมเมนต์ (คั่นด้วยจุลภาคหรือขึ้นบรรทัดใหม่)</label>
                <textarea id="lv-words" name="banned_words" rows="3" maxlength="5000" class="tp-input" style="width:100%;">{{ $v('banned_words', 'live.banned_words') }}</textarea>
                <div style="font-size:11.5px; color:var(--ink2); margin-top:6px;">คำที่ตรงจะถูกแทนด้วย *** ก่อนแสดง</div>
            </div>
        </div>

        {{-- ส่งต่อ --}}
        <div class="tp-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-tower-broadcast" style="color:var(--accent2);"></i> บริการส่งต่อไลฟ์ (Facebook / YouTube / TikTok)</div>

            <label style="display:flex; align-items:center; gap:10px; min-height:44px; cursor:pointer;">
                <input type="hidden" name="restream_enabled" value="0">
                <input type="checkbox" name="restream_enabled" value="1" @checked($v('restream_enabled', 'live.restream.enabled'))>
                <span style="font-weight:700;">เปิดบริการส่งต่อ</span>
            </label>
            <div style="font-size:11.5px; color:var(--ink2); margin:0 0 12px 28px;">
                สวิตช์นี้ปิดทั้งการส่งต่อและการเก็บค่าบริการได้ทันที · ถ้าต้องเลี่ยงการขายบริการดิจิทัลในแอป ให้ตั้งค่าบริการเป็น "ฟรี" หรือปิดสวิตช์นี้
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                <div>
                    <label for="lv-bill" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ค่าบริการ</label>
                    <select id="lv-bill" name="restream_billing_mode" x-model="mode" class="tp-input" style="width:100%; min-height:44px;">
                        <option value="free">ฟรี</option>
                        <option value="per_minute">คิดต่อนาที (หักกระเป๋าเงินร้าน)</option>
                        <option value="pass">แพ็กรายช่วง (ซื้อด้วยกระเป๋าเงิน)</option>
                    </select>
                </div>
                <div x-show="mode === 'per_minute'" x-cloak>
                    <label for="lv-rpm" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">บาท ต่อนาที ต่อปลายทาง</label>
                    <input id="lv-rpm" type="number" step="0.01" min="0" max="1000" name="restream_rate_per_minute" required class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('restream_rate_per_minute', 'live.restream.rate_per_minute') }}">
                </div>
                <div x-show="mode === 'pass'" x-cloak>
                    <label for="lv-pp" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ราคาแพ็ก (บาท)</label>
                    <input id="lv-pp" type="number" step="0.01" min="0" max="1000000" name="restream_pass_price" required class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('restream_pass_price', 'live.restream.pass_price') }}">
                </div>
                <div x-show="mode === 'pass'" x-cloak>
                    <label for="lv-pd" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">อายุแพ็ก (วัน)</label>
                    <input id="lv-pd" type="number" min="1" max="365" name="restream_pass_days" required class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('restream_pass_days', 'live.restream.pass_days') }}">
                </div>
                <div>
                    <label for="lv-mt" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ปลายทางพร้อมกันสูงสุดต่อไลฟ์</label>
                    <input id="lv-mt" type="number" min="1" max="10" name="restream_max_targets" required class="tp-input" style="width:100%; min-height:44px;" value="{{ $v('restream_max_targets', 'live.restream.max_targets') }}">
                </div>
            </div>
        </div>

        <div style="position:sticky; bottom:12px; z-index:20;">
            <button type="submit" class="tp-btn tp-btn-primary" style="min-height:48px; width:100%;"><i class="fas fa-save"></i> บันทึกการตั้งค่าไลฟ์สด</button>
        </div>
    </form>

    {{-- รายการไลฟ์ --}}
    <div class="tp-card" style="padding:20px;">
        <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-list" style="color:var(--accent2);"></i> ไลฟ์ทั้งหมด</div>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:13px; min-width:720px;">
                <thead>
                    <tr style="text-align:left; color:var(--ink2);">
                        <th style="padding:8px;">ไลฟ์</th>
                        <th style="padding:8px;">ร้าน</th>
                        <th style="padding:8px;">สถานะ</th>
                        <th style="padding:8px;">เวลา</th>
                        <th style="padding:8px; text-align:right;">คนดู (ตอนนี้/สูงสุด)</th>
                        <th style="padding:8px;"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sessions as $session)
                        <tr style="border-top:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent);">
                            <td style="padding:8px; max-width:260px; overflow-wrap:anywhere;">
                                <a href="{{ route('live.show', $session->id) }}" target="_blank" rel="noopener" style="font-weight:700; color:var(--deep1);">#{{ $session->id }} {{ $session->title }}</a>
                            </td>
                            <td style="padding:8px;">{{ $session->store->store_name ?? '—' }}</td>
                            <td style="padding:8px;">
                                {{ $statusLabels[$session->status] ?? $session->status }}
                                @if($session->ended_reason)
                                    <div style="font-size:11.5px; color:var(--ink2);">{{ $reasonLabels[$session->ended_reason] ?? $session->ended_reason }}</div>
                                @endif
                            </td>
                            <td style="padding:8px; white-space:nowrap;">{{ ($session->started_at ?? $session->scheduled_at ?? $session->created_at)?->format('d/m/Y H:i') }}</td>
                            <td style="padding:8px; text-align:right;">{{ number_format((int) $session->viewer_count) }} / {{ number_format((int) $session->peak_viewers) }}</td>
                            <td style="padding:8px; text-align:right;">
                                @if(! $session->isFinished())
                                    <form method="POST" action="{{ route('admin.live.end', $session->id) }}"
                                          onsubmit="return confirm(@js('สั่งจบไลฟ์ #'.$session->id.' ของร้านนี้ใช่ไหม? คนดูจะหลุดทันที'));">
                                        @csrf
                                        <button type="submit" class="tp-btn tp-btn-sm" style="color:var(--tp-bad, #d9534f);">{{ $session->isLive() ? 'สั่งจบ' : 'ยกเลิก' }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="padding:24px; text-align:center; color:var(--ink2);">ยังไม่มีไลฟ์</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:12px;">{{ $sessions->links('components.royal.pagination') }}</div>
    </div>
</div>
@endsection
