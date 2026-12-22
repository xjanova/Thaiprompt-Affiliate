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
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ไลฟ์สดขายของ')

@php
    $v = fn (string $field, string $key) => old($field, $values[$key]);
    $allowedIds = array_map('intval', (array) $values['live.allowed_store_ids']);
    $statusLabels = ['live' => 'กำลังไลฟ์', 'scheduled' => 'ตั้งเวลาไว้', 'ended' => 'จบแล้ว', 'cancelled' => 'ยกเลิก'];
    $reasonLabels = ['host' => 'ร้านจบเอง', 'admin' => 'แอดมินสั่งจบ', 'max_duration' => 'ครบเวลาสูงสุด', 'host_timeout' => 'ร้านหลุดการเชื่อมต่อ', 'disabled' => 'ระบบไลฟ์ถูกปิด', 'stale' => 'ไม่ได้เริ่มตามนัด'];
@endphp

@section('content')
<div class="flex flex-col gap-[18px]" x-data="{ mode: @js((string) $v('restream_billing_mode', 'live.restream.billing_mode')), access: @js((string) $v('access_mode', 'live.access_mode')) }"
>

    <x-royal.page-header title="ไลฟ์สดขายของ" icon="fa-video" sub="ร้านเริ่มไลฟ์จากแอป ลูกค้าดูและสั่งซื้อได้ทั้งแอปและเว็บ · วิดีโอผ่าน Cloudflare Stream · ส่งต่อ Facebook / YouTube / TikTok ผ่านบัญชีของร้านเอง" />

    @if($values['live.enabled'] && ! $configured)
        <div class="tp-card ![padding:12px_16px] ![color:var(--tp-warn,var(--tr-warning))]" role="alert">
            <i class="fas fa-circle-exclamation"></i> ระบบเปิดอยู่แต่ข้อมูล Cloudflare Stream ยังไม่ครบ — ร้านจะเริ่มไลฟ์ไม่ได้
        </div>
    @endif

    <x-royal.stats :items="[
        ['label' => 'กำลังไลฟ์ตอนนี้', 'value' => number_format($stats['live_now']), 'icon' => 'fa-tower-broadcast', 'tone' => $stats['live_now'] > 0 ? 'success' : null],
        ['label' => 'ไลฟ์ 30 วันล่าสุด', 'value' => number_format($stats['sessions_30d']), 'icon' => 'fa-video'],
        ['label' => 'ยอดขายจากไลฟ์ 30 วัน', 'value' => '฿'.number_format($stats['sales_30d'], 2), 'icon' => 'fa-coins'],
        ['label' => 'ค่าบริการส่งต่อ 30 วัน', 'value' => '฿'.number_format($stats['restream_fee_30d'], 2), 'icon' => 'fa-share-nodes'],
    ]" />

    {{-- ปิดระบบขณะมีไลฟ์ออกอากาศอยู่ = ไลฟ์เหล่านั้นถูกจบและย้อนกลับไม่ได้ → ต้องยืนยันก่อน --}}
    <form method="POST" action="{{ route('admin.live.update') }}" autocomplete="off"
          x-data="{ liveOn: @js((bool) $v('enabled', 'live.enabled')) }"
          :data-confirm="@js((bool) $values['live.enabled'] && (int) $stats['live_now'] > 0) && !liveOn ? @js('ปิดระบบจะจบไลฟ์ที่กำลังออกอากาศ '.(int) $stats['live_now'].' รายการทันที ย้อนกลับไม่ได้ ยืนยันไหม?') : false" data-confirm-tone="danger">
        @csrf

        <section class="tr-card">
        {{-- เปิด/ปิดระบบ --}}
        <x-royal.section title="เปิดใช้งาน" icon="fa-power-off">

            <label class="flex items-center gap-[10px] min-h-[44px] cursor-pointer">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" x-ref="enabled" x-model="liveOn" @checked($v('enabled', 'live.enabled'))>
                <span class="font-bold">เปิดระบบไลฟ์สด</span>
            </label>
            <div class="text-[11.5px] text-tr-muted [margin:0_0_12px_28px]">ปิด = ร้านสร้าง/เริ่มไลฟ์ไม่ได้ และหน้าไลฟ์ของลูกค้าแสดงว่ายังไม่เปิดบริการ · ราคาไลฟ์หยุดทันที และไลฟ์ที่ออกอากาศอยู่จะถูกจบภายใน 1 นาที</div>

            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(260px,1fr))] gap-[14px]">
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-access">ร้านที่ไลฟ์ได้</label>
                    <select id="lv-access" name="access_mode" x-model="access" class="tr-select">
                        <option value="all">ทุกร้านที่ผ่านด่านหลังร้าน</option>
                        <option value="allowlist">เฉพาะร้านที่ระบุ (ช่วงทดลอง)</option>
                    </select>
                </div>
                <div x-show="access === 'allowlist'" x-cloak>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-stores">ไอดีร้านที่อนุญาต (คั่นด้วยจุลภาค)</label>
                    <input id="lv-stores" type="text" name="allowed_store_ids" class="tr-input"
                           value="{{ old('allowed_store_ids', implode(', ', $allowedIds)) }}" placeholder="เช่น 12, 34">
                    <div class="text-[11.5px] text-tr-muted mt-[6px]">
                        @forelse($allowedIds as $id)
                            <span class="tp-pill tp-pill-soft ![padding:3px_8px] !m-[2px] inline-block">#{{ $id }} {{ $allowedStores[$id]->store_name ?? 'ไม่พบร้าน' }}</span>
                        @empty
                            ยังไม่ได้ระบุร้าน — โหมดนี้จะยังไม่มีร้านใดไลฟ์ได้
                        @endforelse
                    </div>
                </div>
            </div>
        </x-royal.section>

        {{-- Cloudflare Stream --}}
        <x-royal.section title="Cloudflare Stream" icon="fa-cloud">
            <div class="text-[12px] text-tr-muted mb-[14px]">
                Account ID อยู่ในหน้า Stream ของ Cloudflare · Customer code คือส่วน <code>customer-<strong>xxxx</strong>.cloudflarestream.com</code> ·
                API token ต้องมีสิทธิ์ <strong>Stream: Edit</strong>
            </div>
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(240px,1fr))] gap-[14px]">
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-cf-acc">Account ID</label>
                    <input id="lv-cf-acc" type="text" name="cf_account_id" maxlength="64" class="tr-input" value="{{ $v('cf_account_id', 'live.cf_account_id') }}">
                </div>
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-cf-code">Customer code</label>
                    <input id="lv-cf-code" type="text" name="cf_customer_code" maxlength="64" class="tr-input" value="{{ $v('cf_customer_code', 'live.cf_customer_code') }}">
                </div>
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-cf-token">API token</label>
                    <input id="lv-cf-token" type="password" name="cf_api_token" maxlength="255" class="tr-input" autocomplete="new-password"
                           placeholder="{{ $hasToken ? 'บันทึกไว้แล้ว — เว้นว่างเพื่อใช้ค่าเดิม' : 'วาง token ที่นี่' }}">
                    <div class="text-[11.5px] text-tr-muted mt-[6px]"><i class="fas fa-lock" aria-hidden="true"></i> เข้ารหัสก่อนเก็บ และไม่แสดงค่ากลับ</div>
                </div>
            </div>
        </x-royal.section>

        {{-- ขีดจำกัด --}}
        <x-royal.section title="ขีดจำกัดและการดูแล" icon="fa-sliders">
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(220px,1fr))] gap-[14px]">
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-max">ไลฟ์ได้นานสุด (นาที)</label>
                    <input id="lv-max" type="number" min="10" max="720" name="max_duration_minutes" required class="tr-input" value="{{ $v('max_duration_minutes', 'live.max_duration_minutes') }}">
                    <div class="text-[11.5px] text-tr-muted mt-[6px]">ครบแล้วระบบจบไลฟ์ให้เอง</div>
                </div>
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-keep">เก็บไฟล์อัดไว้ (วัน)</label>
                    <input id="lv-keep" type="number" min="1" max="365" name="recording_keep_days" required class="tr-input" value="{{ $v('recording_keep_days', 'live.recording_keep_days') }}">
                    <div class="text-[11.5px] text-tr-muted mt-[6px]">เกินกำหนดลบออกจาก Cloudflare อัตโนมัติ (ค่าเก็บคิดตามนาทีที่เก็บ)</div>
                </div>
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-rate">คอมเมนต์ได้ต่อคน (ครั้ง/นาที)</label>
                    <input id="lv-rate" type="number" min="1" max="120" name="comment_rate_per_minute" required class="tr-input" value="{{ $v('comment_rate_per_minute', 'live.comment_rate_per_minute') }}">
                </div>
            </div>
            <div class="mt-[14px]">
                <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-words">คำต้องห้ามในคอมเมนต์ (คั่นด้วยจุลภาคหรือขึ้นบรรทัดใหม่)</label>
                <textarea id="lv-words" name="banned_words" rows="3" maxlength="5000" class="tr-textarea">{{ $v('banned_words', 'live.banned_words') }}</textarea>
                <div class="text-[11.5px] text-tr-muted mt-[6px]">คำที่ตรงจะถูกแทนด้วย *** ก่อนแสดง</div>
            </div>
        </x-royal.section>

        {{-- ส่งต่อ --}}
        <x-royal.section title="บริการส่งต่อไลฟ์ (Facebook / YouTube / TikTok)" icon="fa-tower-broadcast">

            <label class="flex items-center gap-[10px] min-h-[44px] cursor-pointer">
                <input type="hidden" name="restream_enabled" value="0">
                <input type="checkbox" name="restream_enabled" value="1" @checked($v('restream_enabled', 'live.restream.enabled'))>
                <span class="font-bold">เปิดบริการส่งต่อ</span>
            </label>
            <div class="text-[11.5px] text-tr-muted [margin:0_0_12px_28px]">
                สวิตช์นี้ปิดทั้งการส่งต่อและการเก็บค่าบริการได้ทันที · ถ้าต้องเลี่ยงการขายบริการดิจิทัลในแอป ให้ตั้งค่าบริการเป็น "ฟรี" หรือปิดสวิตช์นี้
            </div>

            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(220px,1fr))] gap-[14px]">
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-bill">ค่าบริการ</label>
                    <select id="lv-bill" name="restream_billing_mode" x-model="mode" class="tr-select">
                        <option value="free">ฟรี</option>
                        <option value="per_minute">คิดต่อนาที (หักกระเป๋าเงินร้าน)</option>
                        <option value="pass">แพ็กรายช่วง (ซื้อด้วยกระเป๋าเงิน)</option>
                    </select>
                </div>
                <div x-show="mode === 'per_minute'" x-cloak>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-rpm">บาท ต่อนาที ต่อปลายทาง</label>
                    <input id="lv-rpm" type="number" step="0.01" min="0" max="1000" name="restream_rate_per_minute" required class="tr-input" value="{{ $v('restream_rate_per_minute', 'live.restream.rate_per_minute') }}">
                </div>
                <div x-show="mode === 'pass'" x-cloak>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-pp">ราคาแพ็ก (บาท)</label>
                    <input id="lv-pp" type="number" step="0.01" min="0" max="1000000" name="restream_pass_price" required class="tr-input" value="{{ $v('restream_pass_price', 'live.restream.pass_price') }}">
                </div>
                <div x-show="mode === 'pass'" x-cloak>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-pd">อายุแพ็ก (วัน)</label>
                    <input id="lv-pd" type="number" min="1" max="365" name="restream_pass_days" required class="tr-input" value="{{ $v('restream_pass_days', 'live.restream.pass_days') }}">
                </div>
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="lv-mt">ปลายทางพร้อมกันสูงสุดต่อไลฟ์</label>
                    <input id="lv-mt" type="number" min="1" max="10" name="restream_max_targets" required class="tr-input" value="{{ $v('restream_max_targets', 'live.restream.max_targets') }}">
                </div>
            </div>
        </x-royal.section>

        </section>

        <x-royal.savebar label="บันทึกการตั้งค่าไลฟ์สด" />
    </form>

    {{-- รายการไลฟ์ --}}
    <section class="tr-card">
        <div class="tr-card-h !pb-[12px]"><i class="fas fa-list" aria-hidden="true"></i><h2>ไลฟ์ทั้งหมด</h2></div>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ไลฟ์</th>
                        <th>ร้าน</th>
                        <th>สถานะ</th>
                        <th>เวลา</th>
                        <th class="num">คนดู (ตอนนี้/สูงสุด)</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sessions as $session)
                        <tr class="[border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_22%,transparent)]">
                            <td class="max-w-[260px] [overflow-wrap:anywhere]" data-label="ไลฟ์">
                                <a class="font-bold [color:var(--deep1)]" href="{{ route('live.show', $session->id) }}" target="_blank" rel="noopener">#{{ $session->id }} {{ $session->title }}</a>
                            </td>
                            <td data-label="ร้าน">{{ $session->store->store_name ?? '—' }}</td>
                            <td data-label="สถานะ">
                                {{ $statusLabels[$session->status] ?? $session->status }}
                                @if($session->ended_reason)
                                    <div class="text-[11.5px] text-tr-muted">{{ $reasonLabels[$session->ended_reason] ?? $session->ended_reason }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap" data-label="เวลา">{{ ($session->started_at ?? $session->scheduled_at ?? $session->created_at)?->format('d/m/Y H:i') }}</td>
                            <td data-label="คนดู (ตอนนี้/สูงสุด)" class="num">{{ number_format((int) $session->viewer_count) }} / {{ number_format((int) $session->peak_viewers) }}</td>
                            <td class="num">
                                @if(! $session->isFinished())
                                    <form method="POST" action="{{ route('admin.live.end', $session->id) }}"
                                          data-confirm="สั่งจบไลฟ์ #{{ $session->id }} ของร้านนี้ใช่ไหม? คนดูจะหลุดทันที" data-confirm-tone="danger">
                                        @csrf
                                        <button type="submit" class="tp-btn tp-btn-sm ![color:var(--tp-bad,var(--tr-danger))]">{{ $session->isLive() ? 'สั่งจบ' : 'ยกเลิก' }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty title="ยังไม่มีไลฟ์" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        </section>
    {{ $sessions->links('components.royal.pagination') }}
</div>
@endsection
